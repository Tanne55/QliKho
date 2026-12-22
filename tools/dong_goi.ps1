param([string]$OutDir)
# Đóng gói bài nộp. Chạy trong thư mục gốc của dự án:
#   powershell -ExecutionPolicy Bypass -File tools\dong_goi.ps1 [thư mục ra, mặc định nop]
# Script tạo <Mã nhóm>_<Mã lớp>_CodeUngDung.zip (mã nguồn của commit hiện tại) và _DoiTuongCSDL.sql,
# rồi kiểm tra đủ 5 tệp nộp. Mã thoát 1 nếu có lỗi hoặc còn thiếu tệp.
$ErrorActionPreference = 'Stop'
$oldEncoding = [Console]::OutputEncoding
try { [Console]::OutputEncoding = [Text.Encoding]::UTF8 } catch {}

$root = Split-Path -Parent $PSScriptRoot
$failed = $false
$pushed = $false
$tmpZip = $null
$made = @()           # tệp đã tạo xong trong lần chạy này
$outputsMade = $false
try {
    # đường dẫn tương đối người dùng gõ được hiểu theo thư mục đang đứng, nên đổi trước khi Push-Location
    # gõ "thư mục\" trong ngoặc kép có thể làm dấu " dính vào cuối đường dẫn
    if ($OutDir) { $OutDir = $ExecutionContext.SessionState.Path.GetUnresolvedProviderPathFromPSPath($OutDir.TrimEnd('"')) }
    else { $OutDir = Join-Path $root 'nop' }
    # bỏ dấu \ cuối để đường dẫn trong các lệnh gợi ý không làm hỏng dấu ngoặc kép
    $OutDir = [IO.Path]::GetFullPath($OutDir).TrimEnd('\', '/')
    if ($OutDir.EndsWith(':')) { $OutDir += '\.' }
    Push-Location -LiteralPath $root
    $pushed = $true

    # ---- mã nhóm, mã lớp: ghép tên tệp giống docs/report/scripts/build_hqtcsdl.py
    $infoName = 'docs/report/hqtcsdl/thong-tin-nhom.json'
    try { $info = Get-Content -LiteralPath (Join-Path $root $infoName) -Raw -Encoding UTF8 | ConvertFrom-Json }
    catch { throw "Không đọc được $infoName`: $($_.Exception.Message)" }
    $group = "$($info.ma_nhom)".Trim()
    $class = "$($info.ma_lop)".Trim()
    if (-not $group -or -not $class) {
        throw "Chưa có mã nhóm hoặc mã lớp: điền ma_nhom và ma_lop trong $infoName, commit rồi chạy lại."
    }
    if ("$group$class" -match '[\\/:*?"<>|]') {
        throw "$infoName`: ma_nhom / ma_lop chứa ký tự không dùng được trong tên tệp."
    }

    # ---- zip lấy từ commit, nên mọi thay đổi phải được commit trước
    $status = @(git -c core.quotepath=false status --porcelain --untracked-files=normal)
    if ($LASTEXITCODE -ne 0) { throw 'git status thất bại.' }
    if ($status.Count -gt 0) {
        throw ("Còn thay đổi chưa commit, hãy commit (hoặc bỏ) rồi chạy lại:`n" + ($status -join "`n"))
    }

    New-Item -ItemType Directory -Force -Path $OutDir | Out-Null
    $prefix = Join-Path $OutDir "${group}_${class}"
    $zip = "${prefix}_CodeUngDung.zip"
    $objects = "${prefix}_DoiTuongCSDL.sql"

    # ghi ra tên tạm, chỉ đổi thành tên thật sau khi kiểm tra đạt
    $tmpZip = "$zip.$([guid]::NewGuid().ToString('N')).tmp"
    git archive --format=zip -o $tmpZip HEAD
    if ($LASTEXITCODE -ne 0) { throw 'git archive thất bại.' }

    # ---- kiểm tra chính file zip vừa tạo
    Add-Type -AssemblyName System.IO.Compression.FileSystem
    $archive = [IO.Compression.ZipFile]::OpenRead($tmpZip)
    try { $entries = @($archive.Entries | ForEach-Object { $_.FullName }) }
    finally { $archive.Dispose() }

    # mọi tên tệp bắt đầu bằng .env hoặc kết thúc bằng .env (không phân biệt hoa thường), trừ đúng .env.example
    $envName = '(^|/)(\.env[^/]*|[^/]*\.env)$'
    $private = @(
        '(^|/)vendor/'
        '(^|/)storage/framework/sessions/(?!\.gitignore$).'
        '(^|/)storage/.*\.log$'
        '(^|/)nop/'
    ) -join '|'
    $problems = @($entries | Where-Object {
            $_ -match $private -or ($_ -match $envName -and ($_ -split '/')[-1] -cne '.env.example')
        } | ForEach-Object { "  không được có: $_" })
    $problems += @('composer.lock', '.env.example' | Where-Object { $entries -cnotcontains $_ } |
            ForEach-Object { "  thiếu: $_" })
    if ($problems.Count -gt 0) {
        throw ("File zip không đạt nên không được giữ lại:`n" + ($problems -join "`n") +
            "`nSửa trong git (git rm --cached <tệp> hoặc thêm tệp còn thiếu), commit rồi chạy lại.")
    }
    Move-Item -LiteralPath $tmpZip -Destination $zip -Force
    $made += $zip
    Write-Output "Đã tạo: $zip"

    php artisan db:export-objects $objects
    if ($LASTEXITCODE -ne 0) { throw 'php artisan db:export-objects thất bại (đã chạy composer install chưa?).' }
    $outputsMade = $true

    # ---- đủ 5 tệp chưa
    $docx = "${prefix}_BaoCao.docx"
    $pdf = "${prefix}_BaoCao.pdf"
    $howTo = [ordered]@{
        $zip                = 'chạy lại script này'
        "${prefix}_CSDL.sql" = 'làm tay trong SSMS: chuột phải database QLKho2 > Tasks > Generate Scripts, chỉ chọn Tables; ' +
        'Advanced: Types of data = Schema and data, Script Triggers = False, Script USE DATABASE = False; lưu dạng Unicode'
        $objects            = 'chạy lại script này'
        $docx               = "python `"$root\docs\report\scripts\build_hqtcsdl.py`" --nop `"$OutDir`""
        $pdf                = "powershell -ExecutionPolicy Bypass -File `"$root\docs\report\scripts\word_finalize.ps1`" `"$docx`" `"$pdf`""
    }
    $missing = @($howTo.Keys | Where-Object { -not (Test-Path -LiteralPath $_ -PathType Leaf) })
    if ($missing.Count -gt 0) {
        throw ("Còn thiếu $($missing.Count)/5 tệp nộp:`n" +
            (($missing | ForEach-Object { "  $_`n      cách tạo: $($howTo[$_])" }) -join "`n"))
    }
    Write-Output "Đủ 5 tệp nộp trong $OutDir (thời điểm ghi cuối):"
    foreach ($file in $howTo.Keys) {
        Write-Output ("  {0:dd/MM/yyyy HH:mm:ss}  {1}" -f (Get-Item -LiteralPath $file).LastWriteTime, $file)
    }

    # ---- tệp làm tay có cũ hơn mã nguồn không: chỉ cảnh báo, không đổi mã thoát
    $reportSources = @('docs/report/hqtcsdl', 'database/sql')
    $checks = @(
        @{ File = $docx; Paths = $reportSources }
        @{ File = $pdf; Paths = $reportSources }
        @{ File = "${prefix}_CSDL.sql"; Paths = @('database/migrations') }
    )
    foreach ($check in $checks) {
        $paths = $check.Paths
        $seconds = git log -1 --format=%ct HEAD -- $paths
        if ($LASTEXITCODE -ne 0) { throw 'git log thất bại.' }
        if (-not $seconds) { continue }
        $committed = [DateTimeOffset]::FromUnixTimeSeconds([long]$seconds)
        if ((Get-Item -LiteralPath $check.File).LastWriteTimeUtc -lt $committed.UtcDateTime) {
            Write-Output ("CẢNH BÁO: $($check.File) cũ hơn commit mới nhất của $($paths -join ', ') " +
                "($($committed.LocalDateTime.ToString('dd/MM/yyyy HH:mm:ss'))); hãy tạo lại nếu nội dung đã đổi.")
        }
    }
}
catch {
    $failed = $true
    [Console]::Error.WriteLine($_.Exception.Message)
    if (-not $outputsMade -and $OutDir -and (Test-Path -LiteralPath $OutDir -PathType Container) -and
        (Get-ChildItem -LiteralPath $OutDir -File | Where-Object { $made -notcontains $_.FullName })) {
        $except = if ($made) { " (trừ $($made -join ', '))" } else { '' }
        [Console]::Error.WriteLine("Lưu ý: các tệp đang có trong $OutDir$except là của lần chạy trước, không phải lần này.")
    }
}
finally {
    # chỉ xóa tệp tạm do chính lần chạy này tạo
    if ($tmpZip -and (Test-Path -LiteralPath $tmpZip)) { Remove-Item -LiteralPath $tmpZip -Force -ErrorAction SilentlyContinue }
    if ($pushed) { Pop-Location }
    try { [Console]::OutputEncoding = $oldEncoding } catch {}
}
if ($failed) { exit 1 }
exit 0
