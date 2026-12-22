param(
    [string]$Database = 'QLKho2',
    [string]$OutDir,
    [string]$Server = 'localhost',   # instance có tên: -Server localhost\SQLEXPRESS
    [string]$MaNhom,
    [string]$MaLop,
    [string]$SmoDir                  # thư mục chứa Microsoft.SqlServer.Smo.dll, nếu script không tự tìm được
)
# Xuất bảng + dữ liệu ra <Mã nhóm>_<Mã lớp>_CSDL.sql (chỉ đọc database, dùng Windows Authentication):
#   powershell -ExecutionPolicy Bypass -File tools\xuat_csdl.ps1 [-Database QLKho2] [-OutDir nop]
# Cấu trúc bảng do SMO (thư viện của SSMS) sinh ra. Dữ liệu được sinh bằng câu SELECT để bỏ được giá trị riêng tư.
$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
$tmp = $null
$connection = $null
$failed = $false
$oldEncoding = [Console]::OutputEncoding
try { [Console]::OutputEncoding = [Text.Encoding]::UTF8 } catch {}
try {
    # ---- tên tệp ra
    if (-not $MaNhom -or -not $MaLop) {
        $infoName = 'docs/report/hqtcsdl/thong-tin-nhom.json'
        try { $info = Get-Content -LiteralPath (Join-Path $root $infoName) -Raw -Encoding UTF8 | ConvertFrom-Json }
        catch { throw "Không đọc được $infoName`: $($_.Exception.Message)" }
        if (-not $MaNhom) { $MaNhom = "$($info.ma_nhom)" }
        if (-not $MaLop) { $MaLop = "$($info.ma_lop)" }
    }
    $MaNhom = $MaNhom.Trim()
    $MaLop = $MaLop.Trim()
    if (-not $MaNhom -or -not $MaLop) {
        throw 'Chưa có mã nhóm hoặc mã lớp: điền ma_nhom và ma_lop trong docs/report/hqtcsdl/thong-tin-nhom.json rồi chạy lại.'
    }
    if ("$MaNhom$MaLop" -match '[\\/:*?"<>|]') { throw 'Mã nhóm / mã lớp chứa ký tự không dùng được trong tên tệp.' }
    if ($OutDir) { $OutDir = $ExecutionContext.SessionState.Path.GetUnresolvedProviderPathFromPSPath($OutDir.TrimEnd('"')) }
    else { $OutDir = Join-Path $root 'nop' }
    $target = Join-Path $OutDir "${MaNhom}_${MaLop}_CSDL.sql"

    # ---- tìm SMO: bản đã đăng ký trong GAC (cài cùng SQL Server / SQLPS), rồi MDS5xSMO và module SqlServer
    $places = @()
    if ($SmoDir) { $places += $SmoDir }
    else {
        $places += 17, 16, 15
        $places += @(Get-Item -ErrorAction SilentlyContinue -Path @(
                "$env:ProgramFiles\Microsoft SQL Server\*\Shared\MDS5xSMO"
                "$env:ProgramFiles\WindowsPowerShell\Modules\SqlServer\*"
            ) | ForEach-Object { $_.FullName })
    }
    $loaded = $false
    foreach ($place in $places) {
        try {
            if ($place -is [int]) {
                foreach ($name in 'Smo', 'ConnectionInfo') {
                    Add-Type -AssemblyName "Microsoft.SqlServer.$name, Version=$place.0.0.0, Culture=neutral, PublicKeyToken=89845dcd8080cc91"
                }
            }
            else {
                $dll = Join-Path $place 'Microsoft.SqlServer.Smo.dll'
                if (-not (Test-Path -LiteralPath $dll)) { continue }
                # các DLL phụ thuộc nằm cùng thư mục nhưng khác phiên bản được yêu cầu: nạp theo tên
                if (-not ('SmoResolver' -as [type])) {
                    Add-Type -TypeDefinition @'
using System; using System.IO; using System.Reflection;
public static class SmoResolver {
    public static void Use(string dir) {
        AppDomain.CurrentDomain.AssemblyResolve += (s, e) => {
            string path = Path.Combine(dir, new AssemblyName(e.Name).Name + ".dll");
            return File.Exists(path) ? Assembly.LoadFrom(path) : null;
        };
    }
}
'@
                }
                [SmoResolver]::Use($place)
                Add-Type -Path $dll
                Add-Type -Path (Join-Path $place 'Microsoft.SqlServer.ConnectionInfo.dll')
            }
            # tạo thử đối tượng: thiếu DLL phụ thuộc thì lỗi ngay ở đây
            $connection = New-Object Microsoft.SqlServer.Management.Common.ServerConnection
            $smo = New-Object Microsoft.SqlServer.Management.Smo.Server $connection
            $loaded = $true
            break
        }
        catch { $connection = $null }
    }
    if (-not $loaded) {
        throw ('Không nạp được thư viện SMO (Microsoft.SqlServer.Smo.dll). Chỉ thư mục có DLL này cùng các DLL ' +
            'phụ thuộc bằng -SmoDir (thư mục IDE của SSMS 22 không dùng được), hoặc làm tay ' +
            "trong SSMS: chuột phải database $Database > Tasks > Generate Scripts, chỉ chọn Tables; Advanced: Types of data = " +
            'Schema and data, Script Triggers = False, Script USE DATABASE = False; lưu dạng Unicode. Nhớ xóa giá trị ' +
            'remember_token và dữ liệu của personal_access_tokens, password_resets, failed_jobs.')
    }

    # ---- kết nối
    $connection.ServerInstance = $Server
    $connection.LoginSecure = $true
    $connection.TrustServerCertificate = $true
    try { $connection.Connect() }
    catch { throw "Không kết nối được SQL Server '$Server': $($_.Exception.GetBaseException().Message)" }
    $db = $smo.Databases[$Database]
    if (-not $db) { throw "Không có database '$Database' trên SQL Server '$Server'." }
    $tables = @($db.Tables | Where-Object { -not $_.IsSystemObject } | Sort-Object Schema, Name)
    if ($tables.Count -eq 0) { throw "Database '$Database' không có bảng nào." }

    $options = New-Object Microsoft.SqlServer.Management.Smo.ScriptingOptions
    $options.DriPrimaryKey = $true
    $options.DriUniqueKeys = $true
    $options.DriDefaults = $true
    $options.DriChecks = $true
    $options.Indexes = $true
    $options.NoCollation = $false

    $sql = New-Object Text.StringBuilder
    function Add-Batch([string[]]$lines) {
        $text = ($lines | ForEach-Object { $_.Trim() -replace '\r?\n', "`r`n" }) -join "`r`n"
        [void]$sql.Append("$text`r`nGO`r`n")
    }
    Add-Batch @(
        '-- Code CSDL: các bảng và dữ liệu.'
        '-- Cách chạy (SSMS hoặc sqlcmd):'
        '--   1. Tạo một database trống: CREATE DATABASE <tên> COLLATE Vietnamese_100_CI_AS;'
        '--   2. Chọn database đó rồi chạy tệp này.'
        '--   3. Chạy tiếp tệp _DoiTuongCSDL.sql (view, function, procedure, trigger, phân quyền).'
        '-- Chạy bằng sqlcmd thì thêm tùy chọn -x, để chữ trong dữ liệu không bị hiểu là biến của sqlcmd.'
        'SET NOCOUNT ON;'
        'SET ANSI_NULLS ON;'
        'SET QUOTED_IDENTIFIER ON;'
    )
    # chọn nhầm database: báo một lỗi rồi không chạy gì nữa (SET NOEXEC OFF ở cuối tệp)
    Add-Batch @(
        "IF DB_NAME() IN (N'master', N'model', N'msdb', N'tempdb') OR EXISTS (SELECT 1 FROM sys.tables WHERE is_ms_shipped = 0)"
        'BEGIN'
        "    RAISERROR(N'Không chạy: hãy chọn một database trống (không phải database hệ thống, chưa có bảng) rồi chạy lại. Cửa sổ này đã chuyển sang tempdb.', 16, 1);"
        '    USE tempdb;   -- để các batch sau không bị kiểm tra theo bảng đang có'
        '    SET NOEXEC ON;'
        'END'
    )

    # ---- 1. bảng, khóa, mặc định, chỉ mục
    foreach ($table in $tables) { foreach ($statement in $table.Script($options)) { Add-Batch $statement } }

    # ---- 2. dữ liệu: SQL Server tự viết từng giá trị thành hằng SQL
    $noData = 'personal_access_tokens', 'password_resets', 'failed_jobs'
    # Trong hằng chuỗi T-SQL, "\" đứng trước xuống dòng bị nuốt mất (LF, CRLF: mất cả hai; chỉ CR: mất "\").
    foreach ($table in $tables) {
        if ($noData -contains $table.Name) { continue }
        $names = @()
        $values = @()
        foreach ($column in $table.Columns) {
            if ($column.Computed) { continue }
            $name = '[' + $column.Name.Replace(']', ']]') + ']'
            $type = $column.DataType.SqlDataType.ToString()
            $text = "REPLACE(CONVERT(nvarchar(max), $name) COLLATE Latin1_General_100_BIN2, N'''', N'''''')"
            # viết thêm "\" (và với LF, CRLF thêm một lần xuống dòng); giữ đúng thứ tự ba lệnh này
            $text = "REPLACE($text, N'\' + NCHAR(13), N'\\' + NCHAR(13))"
            $text = "REPLACE($text, N'\' + NCHAR(13) + NCHAR(10), N'\' + NCHAR(13) + NCHAR(10) + NCHAR(13) + NCHAR(10))"
            $text = "REPLACE($text, N'\' + NCHAR(10), N'\\' + NCHAR(10) + NCHAR(10))"
            $value = switch -Regex ($type) {
                '^N?(Var)?Char(Max)?$' { "N'N''' + $text + N''''"; break }
                '^(TinyInt|SmallInt|Int|BigInt|Bit|Decimal|Numeric)$' { "CONVERT(nvarchar(50), $name)"; break }
                '^(Date|DateTime|DateTime2|SmallDateTime)$' { "N'''' + CONVERT(nvarchar(40), $name, 126) + N''''"; break }
                default { throw "Chưa hỗ trợ kiểu $type (cột $($table.Name).$($column.Name))." }
            }
            if ($table.Name -eq 'users' -and $column.Name -eq 'remember_token') { $value = 'NULL' }
            $names += $name
            $values += "ISNULL($value, N'NULL')"
        }
        $full = "[$($table.Schema)].[$($table.Name)]"
        $order = if ($table.Columns | Where-Object Identity) { ' ORDER BY ' + ($table.Columns | Where-Object Identity).Name }
        # đối số đầu là nvarchar(max) để CONCAT không cắt dòng dài ở 4000 ký tự
        $query = "SELECT CONCAT(CONVERT(nvarchar(max), N''), $($values -join ", N', ', "), N'') FROM $full$order"
        $rows = $db.ExecuteWithResults($query).Tables[0].Rows
        if ($rows.Count -eq 0) { continue }
        $identity = [bool]($table.Columns | Where-Object Identity)
        if ($identity) { Add-Batch "SET IDENTITY_INSERT $full ON;" }
        $insert = "INSERT INTO $full ($($names -join ', ')) VALUES ("
        $count = 0
        foreach ($row in $rows) {
            # không qua Add-Batch: xuống dòng bên trong dữ liệu phải giữ nguyên
            [void]$sql.Append("$insert$($row[0]));`r`n")
            if (++$count % 500 -eq 0) { [void]$sql.Append("GO`r`n") }
        }
        [void]$sql.Append("GO`r`n")
        if ($identity) { Add-Batch "SET IDENTITY_INSERT $full OFF;" }
    }

    # ---- 3. khóa ngoại, sau khi đã có đủ dữ liệu
    foreach ($table in $tables) {
        foreach ($key in $table.ForeignKeys) { foreach ($statement in $key.Script()) { Add-Batch $statement } }
    }
    Add-Batch 'SET NOEXEC OFF;'

    # ---- ghi ra tên tạm rồi mới đổi tên, để lỗi giữa chừng không làm hỏng tệp đang có
    try {
        New-Item -ItemType Directory -Force -Path $OutDir | Out-Null
        if (Test-Path -LiteralPath $target -PathType Container) { throw 'đang có thư mục trùng tên tệp' }
        $tmp = "$target.$([guid]::NewGuid().ToString('N')).tmp"
        [IO.File]::WriteAllText($tmp, $sql.ToString(), (New-Object Text.UTF8Encoding $true))
        Move-Item -LiteralPath $tmp -Destination $target -Force
    }
    catch { throw "Không ghi được $target (tệp đang mở ở chương trình khác, hoặc không có quyền ghi): $($_.Exception.Message)" }
    Write-Output "Đã tạo: $target ($($tables.Count) bảng)"
}
catch {
    $failed = $true
    [Console]::Error.WriteLine("LỖI: $($_.Exception.Message)")
}
finally {
    if ($tmp -and (Test-Path -LiteralPath $tmp)) { Remove-Item -LiteralPath $tmp -Force -ErrorAction SilentlyContinue }
    if ($connection) { $connection.Disconnect() }
    try { [Console]::OutputEncoding = $oldEncoding } catch {}
}
if ($failed) { exit 1 }
exit 0
