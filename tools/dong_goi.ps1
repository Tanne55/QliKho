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
try {
    # đường dẫn tương đối người dùng gõ được hiểu theo thư mục đang đứng, nên đổi trước khi Push-Location
    if ($OutDir) { $OutDir = $ExecutionContext.SessionState.Path.GetUnresolvedProviderPathFromPSPath($OutDir) }
    else { $OutDir = Join-Path $root 'nop' }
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

    git archive --format=zip -o $zip HEAD
    if ($LASTEXITCODE -ne 0) { throw 'git archive thất bại.' }

    # ---- kiểm tra chính file zip vừa tạo
    Add-Type -AssemblyName System.IO.Compression.FileSystem
    $archive = [IO.Compression.ZipFile]::OpenRead($zip)
    try { $entries = @($archive.Entries | ForEach-Object { $_.FullName }) }
    finally { $archive.Dispose() }

    $private = @(
        '(^|/)\.env(\.(?!example$)[^/]*)?$'               # .env, .env.backup, ... (trừ .env.example)
        '(^|/)vendor/'
        '(^|/)storage/framework/sessions/(?!\.gitignore$).'
        '(^|/)storage/.*\.log$'
        '(^|/)nop/'
    ) -join '|'
    $problems = @($entries | Where-Object { $_ -match $private } | ForEach-Object { "  không được có: $_" })
    $problems += @('composer.lock', '.env.example' | Where-Object { $entries -cnotcontains $_ } |
            ForEach-Object { "  thiếu: $_" })
    if ($problems.Count -gt 0) {
        Remove-Item -LiteralPath $zip -Force
        throw ("File zip không đạt nên đã bị xóa:`n" + ($problems -join "`n") +
            "`nSửa trong git (git rm --cached <tệp> hoặc thêm tệp còn thiếu), commit rồi chạy lại.")
    }
    Write-Output "Đã tạo: $zip"

    php artisan db:export-objects $objects
    if ($LASTEXITCODE -ne 0) { throw 'php artisan db:export-objects thất bại (đã chạy composer install chưa?).' }

    # ---- đủ 5 tệp chưa
    $docx = "${prefix}_BaoCao.docx"
    $pdf = "${prefix}_BaoCao.pdf"
    $howTo = [ordered]@{
        $zip                = 'chạy lại script này'
        "${prefix}_CSDL.sql" = 'làm tay trong SSMS: chuột phải database QLKho2 > Tasks > Generate Scripts, chỉ chọn Tables; ' +
        'Advanced: Types of data = Schema and data, Script Triggers = False, Script USE DATABASE = False; lưu dạng Unicode'
        $objects            = 'chạy lại script này'
        $docx               = "python docs/report/scripts/build_hqtcsdl.py --nop `"$OutDir`""
        $pdf                = "powershell -ExecutionPolicy Bypass -File docs/report/scripts/word_finalize.ps1 `"$docx`" `"$pdf`""
    }
    $missing = @($howTo.Keys | Where-Object { -not (Test-Path -LiteralPath $_ -PathType Leaf) })
    if ($missing.Count -gt 0) {
        throw ("Còn thiếu $($missing.Count)/5 tệp nộp:`n" +
            (($missing | ForEach-Object { "  $_`n      cách tạo: $($howTo[$_])" }) -join "`n"))
    }
    Write-Output "Đủ 5 tệp nộp trong $OutDir"
}
catch {
    $failed = $true
    [Console]::Error.WriteLine($_.Exception.Message)
}
finally {
    if ($pushed) { Pop-Location }
    try { [Console]::OutputEncoding = $oldEncoding } catch {}
}
if ($failed) { exit 1 }
exit 0
