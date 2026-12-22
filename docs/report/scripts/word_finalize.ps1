param([string]$Docx, [string]$Pdf)
# Mở báo cáo bằng Word, cập nhật SEQ / TOC / danh mục hình-bảng-mã nguồn, lưu lại và xuất PDF.
$word = New-Object -ComObject Word.Application
$word.Visible = $false
$word.DisplayAlerts = 0
try {
    $doc = $word.Documents.Open($Docx, $false, $false)
    for ($pass = 0; $pass -lt 2; $pass++) {
        $doc.Fields.Update() | Out-Null
        foreach ($toc in $doc.TablesOfContents) { $toc.Update() | Out-Null }
        foreach ($tof in $doc.TablesOfFigures) { $tof.Update() | Out-Null }
        $doc.Repaginate()
    }
    "pages: " + $doc.ComputeStatistics(2)
    "tocs: " + $doc.TablesOfContents.Count + " | figure lists: " + $doc.TablesOfFigures.Count
    $doc.Save()
    $doc.SaveAs2($Pdf, 17)
    $doc.Close($false)
    "ok"
}
finally {
    $word.Quit()
    [System.Runtime.InteropServices.Marshal]::ReleaseComObject($word) | Out-Null
}
