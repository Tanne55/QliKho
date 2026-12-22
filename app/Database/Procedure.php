<?php

namespace App\Database;

use App\Exceptions\BusinessException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use LogicException;
use PDO;
use PDOException;

/**
 * Gọi procedure / function của SQL Server. THROW 50000 được đổi thành BusinessException.
 */
class Procedure
{
    /**
     * @param array<string, string> $outs tham số OUTPUT: [tên => kiểu SQL]
     * @return array giá trị các tham số OUTPUT
     */
    public static function call(string $name, array $args = [], array $outs = []) : array
    {
        // Trigger lỗi làm transaction "doomed", ROLLBACK trong procedure hủy luôn transaction ngoài
        if (DB::transactionLevel() > 0) {
            throw new LogicException("Không gọi procedure trong DB::transaction");
        }

        $sql = "SET NOCOUNT ON; ";
        $params = array_fill(0, count($args), "?");

        foreach ($outs as $out => $type) {
            $sql .= "DECLARE @{$out} {$type}; ";
            $params[] = "@{$out} OUTPUT";
        }

        $sql .= "EXEC dbo.{$name} " . implode(", ", $params) . ";";

        if ($outs) {
            $sql .= " SELECT " . implode(", ", array_map(fn ($out) => "@{$out} AS {$out}", array_keys($outs))) . ";";
        }

        $sets = self::run($sql, $args);

        // SELECT các OUTPUT là result set cuối cùng
        return $outs ? (array) end($sets)[0] : [];
    }

    /**
     * @return object[] result set đầu tiên procedure trả về
     */
    public static function select(string $name, array $args = []) : array
    {
        $sql = "SET NOCOUNT ON; EXEC dbo.{$name} " . self::placeholders($args) . ";";

        return self::run($sql, $args)[0] ?? [];
    }

    public static function scalar(string $function, array $args = [])
    {
        $sql = "SELECT dbo.{$function}(" . self::placeholders($args) . ") AS v";

        return self::run($sql, $args)[0][0]->v;
    }

    /**
     * Thông báo của lỗi nghiệp vụ (THROW 50000) đã bỏ tiền tố driver; null nếu là lỗi khác.
     */
    public static function businessMessage(PDOException $e) : ?string
    {
        if (($e->errorInfo[1] ?? null) != 50000) {
            return null;
        }

        return preg_replace('/^(\[[^\]]*\])+\s*/', "", $e->errorInfo[2]);
    }

    private static function placeholders(array $args) : string
    {
        return implode(", ", array_fill(0, count($args), "?"));
    }

    /**
     * Chạy batch và đọc hết mọi rowset: lỗi trong procedure có thể chỉ hiện khi sang rowset sau.
     *
     * @return array<int, object[]> các result set có cột
     */
    private static function run(string $sql, array $args) : array
    {
        $connection = DB::connection();
        $args = $connection->prepareBindings($args);

        try {
            $statement = $connection->getPdo()->prepare($sql);
            $statement->execute($args);

            $sets = [];
            do {
                if ($statement->columnCount() > 0) {
                    $sets[] = $statement->fetchAll(PDO::FETCH_OBJ);
                }
            } while ($statement->nextRowset());

            return $sets;
        } catch (PDOException $e) {
            $message = self::businessMessage($e);

            if ($message !== null) {
                throw new BusinessException($message);
            }

            // Giữ nguyên kiểu lỗi như truy vấn Eloquent để Handler xử lý (23000...)
            throw new QueryException($sql, $args, $e);
        }
    }
}
