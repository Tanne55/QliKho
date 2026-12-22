<?php

namespace Tests\Feature\Database;

use App\Database\Procedure;
use App\Database\SqlObjectLoader;
use App\Exceptions\BusinessException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use LogicException;
use Tests\TestCase;
use Tests\TruncatesDatabase;

/**
 * Hạ tầng đối tượng CSDL: loader, helper gọi procedure, bảng mới.
 */
class InfrastructureTest extends TestCase
{
    use TruncatesDatabase;

    protected function tearDown() : void
    {
        (new SqlObjectLoader)->dropAll($this->fixtures());
        parent::tearDown();
    }

    public function test_type_of_maps_prefixes() : void
    {
        $this->assertSame('VIEW', SqlObjectLoader::typeOf('vw_a'));
        $this->assertSame('PROCEDURE', SqlObjectLoader::typeOf('tx_a'));
        $this->assertSame('TRIGGER', SqlObjectLoader::typeOf('trg_a'));

        $this->expectException(InvalidArgumentException::class);
        SqlObjectLoader::typeOf('x_a');
    }

    public function test_loader_creates_and_reloads() : void
    {
        $loader = new SqlObjectLoader;

        $this->assertSame(['fn_fixture_add', 'sp_fixture_fail'], $loader->load($this->fixtures()));
        $this->assertEquals(5, Procedure::scalar('fn_fixture_add', [2, 3]));

        $loader->load($this->fixtures());

        $loader->dropAll($this->fixtures());
        $this->assertNull(DB::selectOne("SELECT OBJECT_ID('dbo.fn_fixture_add') AS id")->id);
    }

    public function test_throw_50000_becomes_business_exception() : void
    {
        (new SqlObjectLoader)->load($this->fixtures());

        $this->expectException(BusinessException::class);
        $this->expectExceptionMessage('Lỗi thử có dấu');

        try {
            Procedure::call('sp_fixture_fail');
        } catch (BusinessException $e) {
            $this->assertSame('Lỗi thử có dấu', $e->getMessage());
            throw $e;
        }
    }

    public function test_call_inside_transaction_is_refused() : void
    {
        $this->expectException(LogicException::class);

        DB::transaction(fn () => Procedure::call('sp_fixture_fail'));
    }

    public function test_new_tables_exist() : void
    {
        $this->assertTrue(Schema::hasTable('StockAdjustments'));
        $this->assertTrue(Schema::hasTable('AuditLogs'));
    }

    private function fixtures() : string
    {
        return base_path('tests/fixtures/sql');
    }
}
