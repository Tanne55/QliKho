param([string]$Docx, [string]$Pdf, [int]$TimeoutSec = 300)
# Mở báo cáo bằng Word, cập nhật SEQ / TOC / danh mục hình-bảng-mã nguồn, lưu lại và xuất PDF.
# Lỗi: mã thoát 1, không in "ok", PDF cũ (nếu có) giữ nguyên. Chỉ đóng đúng tiến trình Word mà script tạo ra.
$ErrorActionPreference = 'Stop'
$oldEncoding = [Console]::OutputEncoding
try { [Console]::OutputEncoding = [Text.Encoding]::UTF8 } catch {}

function Test-Writable([string]$Path) {
    try { [IO.File]::Open($Path, 'Open', 'ReadWrite', 'None').Close() }
    catch { throw "Không ghi được $Path (đang mở ở chương trình khác, hoặc chỉ đọc). Hãy đóng nó rồi chạy lại." }
}

$word = $null; $doc = $null; $proc = $null; $tmp = $null; $watch = $null; $failed = $false
$state = [hashtable]::Synchronized(@{})  # tiến trình Word của script, cho luồng canh giờ
$done = New-Object Threading.ManualResetEvent $false
$step = 'kiểm tra file'
try {
    if (-not $Docx -or -not $Pdf) { throw 'Cách dùng: word_finalize.ps1 <file.docx> <file.pdf>' }
    $Docx = $ExecutionContext.SessionState.Path.GetUnresolvedProviderPathFromPSPath($Docx)
    $Pdf = $ExecutionContext.SessionState.Path.GetUnresolvedProviderPathFromPSPath($Pdf)
    if (-not (Test-Path -LiteralPath $Docx -PathType Leaf)) { throw "Không thấy file $Docx" }
    # kiểm tra trước khi mở Word: file đang bị giữ làm Word ẩn hiện hộp thoại và treo, hoặc SaveAs2 báo lỗi
    Test-Writable $Docx
    if (Test-Path -LiteralPath $Pdf) { Test-Writable $Pdf }

    $step = 'khởi động Word'
    Add-Type -Namespace BaoCao -Name Win32 -MemberDefinition @'
[DllImport("user32.dll", CharSet = CharSet.Unicode)] public static extern IntPtr FindWindow(string className, string title);
[DllImport("user32.dll")] public static extern uint GetWindowThreadProcessId(IntPtr hWnd, out uint processId);
'@
    # canh giờ chạy từ trước khi mở Word: quá giờ thì tắt Word của mình để lệnh COM đang treo báo lỗi;
    # nếu treo trước khi biết mã tiến trình thì không đoán, chỉ dừng script
    $watch = [powershell]::Create().AddScript({
            param($done, $state, $ms)
            if ($done.WaitOne($ms)) { return }
            for ($i = 0; $i -lt 300 -and -not $state.proc; $i++) { if ($done.WaitOne(100)) { return } }
            if ($state.proc) {
                if (-not $state.proc.HasExited) { $state.proc.Kill() }
                'timeout'
            }
            else {
                [Console]::Error.WriteLine('LỖI word_finalize: quá giờ khi đang khởi động Word. PDF chưa được cập nhật.')
                [Console]::Error.WriteLine('Có thể còn một WINWORD.EXE ẩn: xem trong Task Manager (tab Details).')
                [Environment]::Exit(1)
            }
        }).AddArgument($done).AddArgument($state).AddArgument($TimeoutSec * 1000)
    $running = $watch.BeginInvoke()
    $startedAt = Get-Date
    $word = New-Object -ComObject Word.Application
    if ($word.Visible -or $word.Documents.Count -gt 0) {
        $word = $null
        throw 'COM trả về một cửa sổ Word đang chạy; không đụng vào nó.'
    }
    # lấy mã tiến trình của đúng Word này: đặt tiêu đề riêng rồi tìm cửa sổ (ẩn) mang tiêu đề đó
    $tag = "baocao-$([guid]::NewGuid().ToString('N'))"
    $word.Caption = $tag
    $window = [BaoCao.Win32]::FindWindow('OpusApp', $tag)
    if ($window -eq [IntPtr]::Zero) { throw 'Không xác định được tiến trình Word vừa tạo.' }
    $id = [uint32]0
    [void][BaoCao.Win32]::GetWindowThreadProcessId($window, [ref]$id)
    $own = Get-Process -Id $id
    if ($own.ProcessName -ne 'WINWORD' -or $own.StartTime -lt $startedAt.AddSeconds(-2)) {
        $word = $null
        throw 'COM trả về một cửa sổ Word đang chạy; không đụng vào nó.'
    }
    $proc = $own
    $null = $proc.Handle  # giữ handle: Kill() sau này không thể trúng tiến trình khác trùng mã
    $state.proc = $proc
    $word.DisplayAlerts = 0

    $step = 'mở docx'
    $doc = $word.Documents.Open($Docx, $false, $false)
    if ($doc.ReadOnly) { throw "$Docx chỉ mở được ở chế độ chỉ đọc." }
    $step = 'cập nhật mục lục'
    for ($pass = 0; $pass -lt 2; $pass++) {
        $doc.Fields.Update() | Out-Null
        foreach ($toc in $doc.TablesOfContents) { $toc.Update() | Out-Null }
        foreach ($tof in $doc.TablesOfFigures) { $tof.Update() | Out-Null }
        $doc.Repaginate()
    }
    $pages = $doc.ComputeStatistics(2)
    $counts = "tocs: $($doc.TablesOfContents.Count) | figure lists: $($doc.TablesOfFigures.Count)"
    $step = 'lưu docx'
    $doc.Save()
    # xuất ra file tạm rồi mới thay file đích, để không bao giờ để lại PDF cũ mà báo "ok"
    $step = 'xuất PDF'
    $tmp = "$Pdf.$([guid]::NewGuid().ToString('N')).pdf"
    $doc.SaveAs2($tmp, 17)
    $doc.Close($false)
    $doc = $null
    $step = 'ghi file PDF'
    if (-not (Test-Path -LiteralPath $tmp)) { throw 'Word không tạo ra file PDF.' }
    for ($try = 1; ; $try++) {
        # trình diệt virus có thể giữ file vừa tạo trong giây lát
        try { Move-Item -LiteralPath $tmp -Destination $Pdf -Force; break }
        catch { if ($try -ge 5) { throw }; Start-Sleep 1 }
    }
    "pages: $pages"
    $counts
    "ok"
}
catch {
    $failed = $true
    $e = $_.Exception
    while ($e.InnerException) { $e = $e.InnerException }
    $code = if ($e -is [Runtime.InteropServices.COMException]) { ' (HRESULT 0x{0:X8})' -f $e.HResult } else { '' }
    [Console]::Error.WriteLine("LỖI word_finalize ở bước '$step'$code`: $($e.Message)")
    [Console]::Error.WriteLine("PDF chưa được cập nhật.")
}
finally {
    if ($word) {
        $others = 0
        try { if ($doc) { $doc.Close($false) } } catch {}
        if (-not ($proc -and $proc.HasExited)) {  # Word đã tắt thì không còn gì để hỏi
            try { $others = @($word.Documents | Where-Object { $_ -and $_.FullName -ne $Docx }).Count } catch {}
        }
        if ($others -gt 0) {
            # có người mở tài liệu khác vào đúng Word này: để nguyên cho họ
            try { $word.Visible = $true } catch {}
            [Console]::Error.WriteLine('Word này đang có tài liệu khác nên không tắt.')
        }
        else {
            # không truyền tham số: Quit($false) báo lỗi trong PowerShell vì tham số COM là ref
            try { $word.Quit() } catch {}
            try { [void][Runtime.InteropServices.Marshal]::ReleaseComObject($word) } catch {}
            if ($proc -and -not $proc.WaitForExit(20000)) {
                [Console]::Error.WriteLine('Word không tự thoát, đã tắt tiến trình do script tạo.')
                $proc.Kill()
            }
        }
    }
    $done.Set() | Out-Null
    if ($watch) {
        if ($watch.EndInvoke($running) -contains 'timeout') {
            [Console]::Error.WriteLine("Quá $TimeoutSec giây: đã tắt Word do script tạo (có thể nó đang chờ một hộp thoại).")
        }
        $watch.Dispose()
    }
    if ($tmp -and (Test-Path -LiteralPath $tmp)) { Remove-Item -LiteralPath $tmp -Force -ErrorAction SilentlyContinue }
    try { [Console]::OutputEncoding = $oldEncoding } catch {}
}
if ($failed) { exit 1 }
exit 0
