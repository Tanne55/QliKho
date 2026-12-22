# Dựng báo cáo BTL cho projectQLKho2 (bản MVC, một kho) bằng python-docx.
# Usage: python build_report.py <project_dir> <data.json> <out.docx>
import json
import os
import re
import sys

from docx import Document
from docx.enum.section import WD_SECTION
from docx.enum.table import WD_TABLE_ALIGNMENT, WD_CELL_VERTICAL_ALIGNMENT
from docx.enum.text import WD_ALIGN_PARAGRAPH, WD_BREAK, WD_LINE_SPACING, WD_TAB_ALIGNMENT
from docx.oxml import OxmlElement
from docx.oxml.ns import qn
from docx.shared import Cm, Pt, RGBColor, Twips

PROJECT, DATA, OUT = sys.argv[1], sys.argv[2], sys.argv[3]
IMG = os.path.join(PROJECT, "docs", "report", "img")
data = json.load(open(DATA, encoding="utf-8"))
T = data["dash"]["Totals"]
P = data["dash"]["Pending"]
C = data["counts"]
ST = data["status"]

FONT = "Times New Roman"
CODE_FONT = "Consolas"


def vn(n, dec=0):
    s = f"{n:,.{dec}f}"
    return s.replace(",", "X").replace(".", ",").replace("X", ".")


# ------------------------------------------------------------------ helpers
doc = Document()


def set_run_font(run, name=FONT, size=None, bold=None, italic=None, color=None):
    run.font.name = name
    rpr = run._element.get_or_add_rPr()
    rfonts = rpr.find(qn("w:rFonts"))
    if rfonts is None:
        rfonts = OxmlElement("w:rFonts")
        rpr.insert(0, rfonts)
    for attr in ("w:ascii", "w:hAnsi", "w:eastAsia", "w:cs"):
        rfonts.set(qn(attr), name)
    if size:
        run.font.size = Pt(size)
    if bold is not None:
        run.bold = bold
    if italic is not None:
        run.italic = italic
    if color:
        run.font.color.rgb = RGBColor.from_string(color)


def style_font(style, name=FONT, size=13, bold=False, italic=False, color="000000"):
    style.font.name = name
    style.font.size = Pt(size)
    style.font.bold = bold
    style.font.italic = italic
    style.font.color.rgb = RGBColor.from_string(color)
    rpr = style.element.get_or_add_rPr()
    rfonts = rpr.find(qn("w:rFonts"))
    if rfonts is None:
        rfonts = OxmlElement("w:rFonts")
        rpr.insert(0, rfonts)
    for attr in list(rfonts.attrib):
        del rfonts.attrib[attr]  # bỏ asciiTheme... để font không bị theme ghi đè
    for attr in ("w:ascii", "w:hAnsi", "w:eastAsia", "w:cs"):
        rfonts.set(qn(attr), name)


def setup_styles():
    normal = doc.styles["Normal"]
    style_font(normal, size=13)
    pf = normal.paragraph_format
    pf.line_spacing = 1.3
    pf.space_after = Pt(6)
    pf.alignment = WD_ALIGN_PARAGRAPH.JUSTIFY

    for name, size, before, after, italic in (("Heading 1", 16, 0, 12, False), ("Heading 2", 14, 12, 6, False),
                                              ("Heading 3", 13, 8, 4, True)):
        st = doc.styles[name]
        style_font(st, size=size, bold=True, italic=italic)
        st.paragraph_format.space_before = Pt(before)
        st.paragraph_format.space_after = Pt(after)
        st.paragraph_format.keep_with_next = True
        st.paragraph_format.alignment = WD_ALIGN_PARAGRAPH.LEFT
        st.paragraph_format.line_spacing = 1.15
    doc.styles["Heading 1"].paragraph_format.page_break_before = True

    cap = doc.styles["Caption"]
    style_font(cap, size=11, italic=True, color="000000")
    cap.paragraph_format.alignment = WD_ALIGN_PARAGRAPH.CENTER
    cap.paragraph_format.space_after = Pt(10)

    for name in ("List Bullet", "List Bullet 2", "List Number"):
        st = doc.styles[name]
        style_font(st, size=13)
        st.paragraph_format.line_spacing = 1.3
        st.paragraph_format.space_after = Pt(3)
        st.paragraph_format.alignment = WD_ALIGN_PARAGRAPH.JUSTIFY

    for name in ("TOC 1", "TOC 2", "TOC 3", "Table of Figures"):
        try:
            st = doc.styles[name]
        except KeyError:
            st = doc.styles.add_style(name, 1)
        style_font(st, size=13, bold=(name == "TOC 1"))
        st.paragraph_format.space_after = Pt(2)
        st.paragraph_format.line_spacing = 1.15


def add_field(paragraph, instr, placeholder=""):
    def fld(t):
        r = paragraph.add_run()
        el = OxmlElement("w:fldChar")
        el.set(qn("w:fldCharType"), t)
        r._element.append(el)
        return r

    fld("begin")
    r = paragraph.add_run()
    it = OxmlElement("w:instrText")
    it.set(qn("xml:space"), "preserve")
    it.text = f" {instr} "
    r._element.append(it)
    fld("separate")
    r = paragraph.add_run(placeholder)
    set_run_font(r)
    fld("end")
    return paragraph


def para(text="", bold=False, italic=False, size=None, align=None, after=None, style=None, keep_next=False):
    p = doc.add_paragraph(style=style)
    if text:
        add_rich(p, text, bold=bold, italic=italic, size=size)
    if align is not None:
        p.alignment = align
    if after is not None:
        p.paragraph_format.space_after = Pt(after)
    if keep_next:
        p.paragraph_format.keep_with_next = True
    return p


def add_rich(p, text, bold=False, italic=False, size=None):
    """**đậm** và `code` trong chuỗi."""
    for part in re.split(r"(\*\*[^*]+\*\*|`[^`]+`)", text):
        if not part:
            continue
        if part.startswith("**"):
            r = p.add_run(part[2:-2])
            set_run_font(r, size=size, bold=True, italic=italic)
        elif part.startswith("`"):
            r = p.add_run(part[1:-1])
            set_run_font(r, name=CODE_FONT, size=(size or 13) - 2, bold=bold, color="1F3864")
        else:
            r = p.add_run(part)
            set_run_font(r, size=size, bold=bold, italic=italic)


def bullets(items, level=1):
    for it in items:
        p = doc.add_paragraph(style="List Bullet" if level == 1 else "List Bullet 2")
        add_rich(p, it)


def h1(text):
    return doc.add_heading(text, level=1)


def h2(text):
    return doc.add_heading(text, level=2)


def h3(text):
    return doc.add_heading(text, level=3)


SEQ_ID = {"Mã nguồn": "MaNguon"}  # tên nhãn SEQ của Word không được chứa dấu cách


def caption(kind, text):
    p = doc.add_paragraph(style="Caption")
    r = p.add_run(f"{kind} ")
    set_run_font(r, size=11, italic=True, bold=True)
    add_field(p, f"SEQ {SEQ_ID.get(kind, kind)} \\* ARABIC", "1")
    for r in p.runs[-3:]:
        set_run_font(r, size=11, italic=True, bold=True)
    r = p.add_run(f": {text}")
    set_run_font(r, size=11, italic=True)
    return p


def figure(file, text, width_cm=15.5):
    p = doc.add_paragraph()
    p.alignment = WD_ALIGN_PARAGRAPH.CENTER
    p.paragraph_format.keep_with_next = True
    p.paragraph_format.space_after = Pt(2)
    p.add_run().add_picture(os.path.join(IMG, file), width=Cm(width_cm))
    caption("Hình", text)


def shade(cell, fill):
    tcpr = cell._element.get_or_add_tcPr()
    shd = OxmlElement("w:shd")
    shd.set(qn("w:val"), "clear")
    shd.set(qn("w:color"), "auto")
    shd.set(qn("w:fill"), fill)
    tcpr.append(shd)


def cell_text(cell, text, bold=False, size=11.5, align=None, italic=False):
    cell.text = ""
    lines = text.split("\n") if isinstance(text, str) else [str(text)]
    for i, line in enumerate(lines):
        p = cell.paragraphs[0] if i == 0 else cell.add_paragraph()
        p.paragraph_format.space_after = Pt(1)
        p.paragraph_format.line_spacing = 1.1
        p.alignment = align if align is not None else WD_ALIGN_PARAGRAPH.LEFT
        if line.startswith("• "):
            p.paragraph_format.left_indent = Cm(0.3)
        add_rich(p, line, bold=bold, italic=italic, size=size)
    cell.vertical_alignment = WD_CELL_VERTICAL_ALIGNMENT.CENTER


def table(headers, rows, widths, cap=None, size=11.5, center_cols=()):
    if cap:
        c = caption("Bảng", cap)
        c.paragraph_format.keep_with_next = True
    t = doc.add_table(rows=1, cols=len(headers))
    t.style = "Table Grid"
    t.alignment = WD_TABLE_ALIGNMENT.CENTER
    t.autofit = False
    for i, h in enumerate(headers):
        cell = t.rows[0].cells[i]
        cell_text(cell, h, bold=True, size=size, align=WD_ALIGN_PARAGRAPH.CENTER)
        shade(cell, "D9E2F3")
    # lặp lại dòng tiêu đề khi bảng sang trang
    trpr = t.rows[0]._tr.get_or_add_trPr()
    th = OxmlElement("w:tblHeader")
    th.set(qn("w:val"), "true")
    trpr.append(th)
    for row in rows:
        cells = t.add_row().cells
        for i, v in enumerate(row):
            cell_text(cells[i], v, size=size, align=WD_ALIGN_PARAGRAPH.CENTER if i in center_cols else None)
    for i, w in enumerate(widths):
        t.columns[i].width = Cm(w)  # gridCol: Word dùng giá trị này khi autofit tắt
        for row in t.rows:
            row.cells[i].width = Cm(w)
    doc.add_paragraph().paragraph_format.space_after = Pt(2)
    return t


def code(src, cap_text):
    c = caption("Mã nguồn", cap_text)
    c.paragraph_format.keep_with_next = True
    c.paragraph_format.space_after = Pt(3)
    t = doc.add_table(rows=1, cols=1)
    t.style = "Table Grid"
    t.alignment = WD_TABLE_ALIGNMENT.CENTER
    t.autofit = False
    t.columns[0].width = Cm(16)
    cell = t.rows[0].cells[0]
    cell.width = Cm(16)
    shade(cell, "F4F6F8")
    lines = src.rstrip().split("\n")
    for i, line in enumerate(lines):
        p = cell.paragraphs[0] if i == 0 else cell.add_paragraph()
        p.paragraph_format.space_after = Pt(0)
        p.paragraph_format.line_spacing = 1.0
        p.alignment = WD_ALIGN_PARAGRAPH.LEFT
        num = p.add_run(f"{i + 1:>3}  ")
        set_run_font(num, name=CODE_FONT, size=8, color="8C8C8C")
        r = p.add_run(line.replace("\t", "    "))
        set_run_font(r, name=CODE_FONT, size=8)
    doc.add_paragraph().paragraph_format.space_after = Pt(2)


def image_placeholder(text, height_cm=6.5):
    t = doc.add_table(rows=1, cols=1)
    t.alignment = WD_TABLE_ALIGNMENT.CENTER
    cell = t.rows[0].cells[0]
    cell.width = Cm(15)
    tcpr = cell._element.get_or_add_tcPr()
    borders = OxmlElement("w:tcBorders")
    for side in ("top", "left", "bottom", "right"):
        b = OxmlElement(f"w:{side}")
        b.set(qn("w:val"), "dashed")
        b.set(qn("w:sz"), "8")
        b.set(qn("w:color"), "8EA9DB")
        borders.append(b)
    tcpr.append(borders)
    shade(cell, "F7F9FC")
    tr = t.rows[0]._tr.get_or_add_trPr()
    h = OxmlElement("w:trHeight")
    h.set(qn("w:val"), str(int(height_cm * 567)))
    h.set(qn("w:hRule"), "exact")
    tr.append(h)
    cell_text(cell, f"[Chèn ảnh chụp màn hình: {text}]", italic=True, size=11, align=WD_ALIGN_PARAGRAPH.CENTER)
    cell.paragraphs[0].runs[0].font.color.rgb = RGBColor.from_string("7F7F7F")
    caption("Hình", text)


# ------------------------------------------------------------------ đọc mã nguồn thật
def read(rel):
    return open(os.path.join(PROJECT, rel), encoding="utf-8").read()


def php_block(rel, start_pattern, include_doc=False):
    """Lấy nguyên một hàm/khối từ dòng khớp start_pattern đến dấu } đóng tương ứng."""
    lines = read(rel).split("\n")
    idx = next(i for i, l in enumerate(lines) if re.search(start_pattern, l))
    start = idx
    if include_doc:
        while start > 0 and lines[start - 1].strip().startswith(("*", "/**")):
            start -= 1
    depth, out, opened = 0, [], False
    for l in lines[start:]:
        out.append(l)
        depth += l.count("{") - l.count("}")
        if "{" in l:
            opened = True
        if opened and depth <= 0:
            break
    indent = min(len(l) - len(l.lstrip()) for l in out if l.strip())
    return "\n".join(l[indent:] for l in out)


def between(rel, start_pattern, end_pattern):
    lines = read(rel).split("\n")
    s = next(i for i, l in enumerate(lines) if re.search(start_pattern, l))
    e = next(i for i in range(s + 1, len(lines)) if re.search(end_pattern, lines[i]))
    out = lines[s:e + 1]
    indent = min(len(l) - len(l.lstrip()) for l in out if l.strip())
    return "\n".join(l[indent:] for l in out)


# ------------------------------------------------------------------ trang & header/footer
setup_styles()
sec = doc.sections[0]
sec.page_height, sec.page_width = Cm(29.7), Cm(21)
sec.left_margin, sec.right_margin = Cm(3), Cm(2)
sec.top_margin, sec.bottom_margin = Cm(2), Cm(2)
sec.different_first_page_header_footer = True


def header_footer(section):
    hp = section.header.paragraphs[0]
    hp.text = ""
    # style Header mặc định có tab giữa (4680) và phải (9360 twips): xóa để dùng tab phải đúng lề 16 cm
    for pos in (4680, 9360):
        hp.paragraph_format.tab_stops.add_tab_stop(Twips(pos), WD_TAB_ALIGNMENT.CLEAR)
    hp.paragraph_format.tab_stops.add_tab_stop(Cm(16), WD_TAB_ALIGNMENT.RIGHT)
    r = hp.add_run("Báo cáo BTL – Hệ thống quản lý kho hàng (QLKho2)\tNhóm [..]")
    set_run_font(r, size=10, italic=True, color="595959")
    pbdr = OxmlElement("w:pBdr")
    b = OxmlElement("w:bottom")
    for k, v in (("w:val", "single"), ("w:sz", "6"), ("w:space", "1"), ("w:color", "A6A6A6")):
        b.set(qn(k), v)
    pbdr.append(b)
    hp._p.get_or_add_pPr().append(pbdr)
    fp = section.footer.paragraphs[0]
    fp.alignment = WD_ALIGN_PARAGRAPH.CENTER
    add_field(fp, "PAGE", "1")
    for r in fp.runs:
        set_run_font(r, size=11)


header_footer(sec)


def lines_from(rel, start_pattern, count):
    """Lấy count dòng bắt đầu từ dòng khớp start_pattern (dùng cho Blade, route)."""
    lines = read(rel).split("\n")
    s = next(i for i, l in enumerate(lines) if re.search(start_pattern, l))
    out = lines[s:s + count]
    indent = min(len(l) - len(l.lstrip()) for l in out if l.strip())
    return "\n".join(l[indent:] for l in out)


R = data["routes"]
N_TESTS = 8

# ------------------------------------------------------------------ TRANG BÌA
def cover_line(text, size=13, bold=False, after=4, italic=False):
    p = para(align=WD_ALIGN_PARAGRAPH.CENTER, after=after)
    r = p.add_run(text)
    set_run_font(r, size=size, bold=bold, italic=italic)
    p.paragraph_format.line_spacing = 1.15
    return p


cover_line("[TÊN TRƯỜNG ĐẠI HỌC]", 14, True, 0)
cover_line("[KHOA / TRƯỜNG ...]", 14, True, 6)
cover_line("──────────────", 12, False, 18)
cover_line("[Logo trường]", 12, italic=True, after=30)
cover_line("BÁO CÁO BÀI TẬP LỚN", 18, True, 6)
cover_line("Môn học: [Tên môn học] – Mã môn học: [....]", 13, False, 24)
cover_line("Chủ đề thực hiện:", 13, False, 4)
cover_line("XÂY DỰNG HỆ THỐNG QUẢN LÝ KHO HÀNG", 20, True, 2)
cover_line("Laravel 9 · MVC (Blade + Bootstrap) · MySQL", 13, False, 26, italic=True)

info = doc.add_table(rows=3, cols=2)
info.alignment = WD_TABLE_ALIGNMENT.CENTER
for i, (k, v) in enumerate((("Giảng viên hướng dẫn:", "[Học hàm, học vị, họ tên GVHD]"),
                            ("Mã lớp:", "[......]"), ("Nhóm:", "[..]"))):
    cell_text(info.rows[i].cells[0], k, bold=True, size=13)
    cell_text(info.rows[i].cells[1], v, size=13)
    info.rows[i].cells[0].width, info.rows[i].cells[1].width = Cm(5.5), Cm(8)
para(after=6)
cover_line("Các thành viên trong nhóm:", 13, True, 4)
members = doc.add_table(rows=1, cols=4)
members.style = "Table Grid"
members.alignment = WD_TABLE_ALIGNMENT.CENTER
for i, h in enumerate(("STT", "Họ và tên", "MSSV", "Nhiệm vụ")):
    cell_text(members.rows[0].cells[i], h, bold=True, align=WD_ALIGN_PARAGRAPH.CENTER)
    shade(members.rows[0].cells[i], "D9E2F3")
for n in range(1, 5):
    cells = members.add_row().cells
    cell_text(cells[0], str(n), align=WD_ALIGN_PARAGRAPH.CENTER)
    for c in cells[1:]:
        cell_text(c, "[..........]")
for row in members.rows:
    for i, w in enumerate((1.3, 5, 2.8, 6.4)):
        row.cells[i].width = Cm(w)
para(after=40)
cover_line("[Địa điểm], tháng [..] năm 2026", 13, False, 0, italic=True)


# ------------------------------------------------------------------ LỜI NÓI ĐẦU
def front_title(text):
    p = para(align=WD_ALIGN_PARAGRAPH.CENTER, after=12)
    p.paragraph_format.page_break_before = True
    r = p.add_run(text)
    set_run_font(r, size=16, bold=True)


front_title("LỜI NÓI ĐẦU")
para("Kho hàng là nơi phát sinh nhiều nghiệp vụ lặp đi lặp lại: nhập hàng từ nhà cung cấp, xuất hàng cho khách, "
     "kiểm tra tồn và lập báo cáo. Khi các nghiệp vụ này còn được ghi chép bằng sổ sách hoặc file Excel rời rạc, "
     "số tồn kho rất dễ bị lệch, khó truy vết ai đã nhập/xuất hàng và báo cáo cuối kỳ tốn nhiều công sức.")
para("Báo cáo này trình bày quá trình nhóm phân tích, thiết kế và xây dựng **QLKho2** – hệ thống quản lý kho hàng trên nền web "
     "cho một cửa hàng có **một kho**. Ứng dụng được viết bằng **Laravel 9** theo mô hình **MVC truyền thống**: controller xử lý "
     "request rồi trả về trang Blade đã có sẵn dữ liệu (hoặc chuyển hướng kèm thông báo), giao diện dùng Bootstrap 5 và gần như "
     "không cần JavaScript. Cấu trúc mã nguồn bám theo mẫu bài quản lý sinh viên (QLSV) đã học: mỗi chức năng là một "
     "`Route::resource`, một controller và bốn view `index / create / edit / show`.")
para("Hệ thống có phân quyền ba vai trò (Quản trị viên, Quản lý kho, Nhân viên kho) bằng middleware, quy trình lập – duyệt phiếu, "
     "thẻ kho theo dõi từng biến động tồn, trang tổng quan và bốn báo cáo có thể tải về dạng CSV hoặc in ra PDF.")
para("Nội dung báo cáo gồm: giới thiệu bài toán và mục tiêu; phân tích yêu cầu, thiết kế kiến trúc và cơ sở dữ liệu; "
     "các tính năng nổi bật (bảo mật, nhất quán tồn kho, xử lý lỗi, báo cáo); cách triển khai và kiểm thử; "
     "kết quả đạt được và đánh giá tổng kết.")
para("Nhóm xin chân thành cảm ơn [học hàm, học vị, họ tên giảng viên] đã tận tình hướng dẫn nhóm trong suốt quá trình thực hiện bài tập lớn này.")
para("Nhóm [..]", italic=True, align=WD_ALIGN_PARAGRAPH.RIGHT)

# ------------------------------------------------------------------ MỤC LỤC & DANH MỤC
front_title("MỤC LỤC")
add_field(para(), 'TOC \\o "1-3" \\h \\z \\u', "[Nhấn chuột phải → Update Field để cập nhật mục lục]")
front_title("DANH MỤC HÌNH ẢNH")
add_field(para(), 'TOC \\h \\z \\c "Hình"', "[Cập nhật danh mục hình]")
p = para("DANH MỤC BẢNG BIỂU", bold=True, align=WD_ALIGN_PARAGRAPH.CENTER, size=16)
p.paragraph_format.space_before = Pt(18)
add_field(para(), 'TOC \\h \\z \\c "Bảng"', "[Cập nhật danh mục bảng]")
p = para("DANH MỤC MÃ NGUỒN", bold=True, align=WD_ALIGN_PARAGRAPH.CENTER, size=16)
p.paragraph_format.space_before = Pt(18)
add_field(para(), 'TOC \\h \\z \\c "MaNguon"', "[Cập nhật danh mục mã nguồn]")

# ================================================================== CHƯƠNG 1
h1("1. Giới thiệu bài toán")
para("Cửa hàng bán lẻ thiết bị điện tử trong bài toán của nhóm có **một kho hàng**, kinh doanh vài chục mã hàng thuộc các nhóm "
     "điện thoại, laptop, máy tính bảng, màn hình, phụ kiện và thiết bị mạng. Mỗi ngày có phiếu nhập từ nhà cung cấp và "
     "phiếu xuất bán cho khách hàng; nhân viên kho lập phiếu, quản lý kho kiểm tra rồi duyệt.")

h2("1.1. Bối cảnh và nhu cầu thực tiễn")
para("**Hiện trạng khi quản lý thủ công:**")
bullets([
    "Số tồn ghi trong sổ hoặc file Excel, cập nhật không kịp nên thường lệch với thực tế.",
    "Không biết ai lập phiếu, ai cho phép xuất; khi thiếu hàng rất khó truy ra nguyên nhân.",
    "Có thể xuất hàng vượt quá số đang có vì không có cơ chế kiểm tra tại thời điểm xuất.",
    "Báo cáo nhập – xuất – tồn cuối tháng phải tổng hợp thủ công, mất thời gian và dễ sai.",
    "Không có cảnh báo khi mặt hàng xuống dưới mức tồn tối thiểu, dẫn tới đứt hàng.",
])
para("**Nhu cầu đặt ra:** một ứng dụng web tập trung, nơi mọi biến động tồn kho đều đi qua chứng từ (phiếu), "
     "phiếu phải được người có thẩm quyền duyệt mới làm thay đổi tồn, mọi thay đổi được ghi lại thành thẻ kho, "
     "và số liệu thống kê, báo cáo được tính tự động từ dữ liệu đó.")

h2("1.2. Mục tiêu hệ thống")
para("**Mục tiêu tổng quát:** xây dựng ứng dụng web quản lý một kho hàng, đảm bảo số tồn luôn chính xác, "
     "có phân quyền rõ ràng và cung cấp thông tin thống kê phục vụ ra quyết định.")
para("**Mục tiêu chức năng:**")
bullets([
    "Đăng ký, đăng nhập, đổi mật khẩu; phân quyền 3 vai trò Quản trị viên / Quản lý kho / Nhân viên kho.",
    "Quản lý danh mục: danh mục sản phẩm, sản phẩm, nhà cung cấp, khách hàng, người dùng (thêm, sửa, xóa, xem chi tiết, tìm kiếm, phân trang).",
    "Lập phiếu nhập, phiếu xuất gồm nhiều dòng sản phẩm; quy trình Nháp → Đã duyệt / Đã hủy.",
    "Theo dõi tồn kho từng sản phẩm, thẻ kho (lịch sử biến động), cảnh báo tồn thấp.",
    "Trang tổng quan và 4 báo cáo: tồn kho, nhập – xuất – tồn theo kỳ, thẻ kho, top sản phẩm; tải CSV và in PDF.",
])
para("**Mục tiêu kỹ thuật:**")
bullets([
    "Viết theo cấu trúc MVC của bài QLSV: `Route::resource`, controller trả `view()` hoặc `redirect()->with('success')`, "
    "view Blade `index / create / edit / show`, không xây dựng API JSON.",
    "Giao diện chủ yếu là Bootstrap 5 và form HTML, gần như không dùng JavaScript.",
    "Phân quyền bằng middleware ở phía server; toàn vẹn tồn kho bằng transaction và khóa dòng, không cho tồn âm.",
    "Cơ sở dữ liệu xây dựng hoàn toàn bằng migration; dữ liệu mẫu sinh bằng factory + seeder.",
    "Có kiểm thử tự động (PHPUnit) cho các luồng nghiệp vụ và phân quyền quan trọng.",
])

h2("1.3. Công nghệ sử dụng")
table(["Thành phần", "Công nghệ", "Vai trò trong dự án"], [
    ["Ngôn ngữ / Framework", "PHP 8.0, Laravel 9.52", "Routing, Eloquent ORM, validation, migration, seeder, middleware, Blade"],
    ["Xác thực", "Laravel session (guard web)", "Đăng nhập bằng `Auth::attempt`, cookie phiên mã hóa, CSRF token trong mọi form"],
    ["Cơ sở dữ liệu", "MySQL / MariaDB 10.4 (XAMPP)", "Lưu 11 bảng nghiệp vụ, transaction InnoDB, khóa ngoại"],
    ["Giao diện", "Blade, Bootstrap 5.3.8 (CDN)", "Layout có navbar theo quyền, bảng, form, phân trang Bootstrap"],
    ["Xuất file", "CSV (PHP `fputcsv`), `window.print()`", "Tải báo cáo mở bằng Excel; in / lưu PDF bằng trình duyệt"],
    ["Dữ liệu mẫu", "Faker (vi_VN)", "Sinh tên, địa chỉ, số điện thoại tiếng Việt"],
    ["Kiểm thử", "PHPUnit 9, RefreshDatabase", "Feature test các trang web trên CSDL kiểm thử riêng qlkho2_test"],
    ["Môi trường", "XAMPP (Apache, MariaDB), artisan serve", "Chạy và phát triển cục bộ"],
], [3.6, 4.6, 7.8], cap="Công nghệ sử dụng trong dự án")

h2("1.4. Quản lý tiến độ công việc")
para("Nhóm chia dự án thành các giai đoạn nối tiếp nhau, mỗi giai đoạn có sản phẩm bàn giao cụ thể để có thể kiểm tra ngay:")
table(["Giai đoạn", "Nội dung", "Sản phẩm bàn giao", "Thời gian"], [
    ["1", "Khảo sát, chọn công nghệ, khởi tạo dự án", "Dự án Laravel 9, cấu hình .env, CSDL qlkho2", "[....]"],
    ["2", "Thiết kế CSDL, viết migration + model", "11 migration nghiệp vụ, 11 model kèm quan hệ", "[....]"],
    ["3", "Factory, seeder, StockService", "Dữ liệu mẫu 6 tháng, lớp nghiệp vụ tồn kho", "[....]"],
    ["4", "Đăng nhập, phân quyền", "AuthController, CheckRole, trang 403", "[....]"],
    ["5", "CRUD danh mục theo mẫu QLSV", "5 resource controller + 4 view mỗi module", "[....]"],
    ["6", "Phiếu nhập / xuất", "Form 5 dòng, duyệt / hủy, thẻ kho", "[....]"],
    ["7", "Tổng quan, báo cáo", "DashboardController, ReportController (4 báo cáo, CSV)", "[....]"],
    ["8", "Kiểm thử", f"{N_TESTS} feature test, kiểm thử thủ công 3 vai trò", "[....]"],
    ["9", "Hoàn thiện, viết báo cáo", "README, tài liệu module, báo cáo", "[....]"],
], [2, 5, 6.5, 2.5], cap="Các giai đoạn thực hiện dự án", center_cols=(0,))

# ================================================================== CHƯƠNG 2
h1("2. Phân tích và thiết kế hệ thống")
h2("2.1. Phân tích yêu cầu")
h3("2.1.1. Tác nhân và biểu đồ Use Case tổng quan")
para("Qua phân tích nghiệp vụ kho, nhóm xác định bốn tác nhân. Ba tác nhân nội bộ có quan hệ **kế thừa quyền**: "
     "Quản lý kho làm được mọi việc của Nhân viên và thêm các quyền quản lý; Quản trị viên làm được mọi việc của Quản lý kho và thêm quyền quản trị người dùng.")
bullets([
    "**Khách (chưa đăng nhập):** chỉ có thể đăng ký tài khoản mới hoặc đăng nhập. Tài khoản tự đăng ký mặc định là Nhân viên kho.",
    "**Nhân viên kho:** xem tổng quan, tồn kho, danh mục; lập phiếu nhập/xuất ở trạng thái nháp; chỉ được sửa, xóa phiếu nháp do chính mình tạo.",
    "**Quản lý kho:** duyệt hoặc hủy phiếu (làm thay đổi tồn kho), quản lý danh mục, xem báo cáo, tải CSV / in PDF.",
    "**Quản trị viên:** toàn quyền, thêm quản lý người dùng, gán vai trò, khóa / mở tài khoản.",
])
figure("uc_tong_quan.png", "Biểu đồ Use Case tổng quan", 14.5)

para("Ma trận phân quyền dưới đây được hiện thực đúng như vậy trong `routes/web.php` (middleware `role`) "
     "và hàm `canEdit()` của các controller phiếu:")
Y, N = "✔", "—"
table(["Chức năng", "Quản trị viên", "Quản lý kho", "Nhân viên"], [
    ["Xem tổng quan, tồn kho, danh mục, danh sách phiếu", Y, Y, Y],
    ["Thêm / sửa / xóa danh mục (SP, danh mục, NCC, KH)", Y, Y, N],
    ["Lập phiếu nhập / xuất (nháp)", Y, Y, Y],
    ["Sửa / xóa phiếu nháp", "Mọi phiếu", "Mọi phiếu", "Chỉ phiếu của mình"],
    ["Duyệt / hủy phiếu (thay đổi tồn kho)", Y, Y, N],
    ["Xem báo cáo, tải CSV / in PDF", Y, Y, N],
    ["Quản lý người dùng, phân quyền, khóa tài khoản", Y, N, N],
], [7.6, 2.8, 2.8, 2.8], cap="Ma trận phân quyền theo vai trò", center_cols=(1, 2, 3))

h3("2.1.2. Biểu đồ trạng thái của phiếu")
para("Phiếu nhập và phiếu xuất dùng chung một vòng đời. Điểm mấu chốt của thiết kế là **chỉ hành động Duyệt mới làm thay đổi tồn kho**; "
     "phiếu nháp có thể sửa, xóa thoải mái mà không ảnh hưởng số liệu. Sau khi duyệt, phiếu trở thành chứng từ lịch sử nên không được sửa hay hủy nữa.")
figure("state_phieu.png", "Biểu đồ trạng thái của phiếu nhập / xuất", 15)

h3("2.1.3. Biểu đồ tuần tự chức năng Duyệt phiếu xuất")
para("Duyệt phiếu xuất là luồng phức tạp nhất vì vừa phải kiểm tra quyền, vừa phải trừ tồn nhiều sản phẩm một cách an toàn. "
     "Biểu đồ tuần tự thể hiện đúng các lớp mà request đi qua trong mã nguồn:")
bullets([
    "Bước 2–3: form POST mang cookie phiên và `_token` đi qua nhóm middleware `web` (kiểm tra CSRF), `auth` và `role:admin,manager`; sai quyền hiện ngay trang 403.",
    "Bước 5–8: `StockService` mở transaction, khóa phiếu và từng dòng sản phẩm bằng `SELECT ... FOR UPDATE`, trừ tồn và ghi thẻ kho.",
    "Nhánh không đủ tồn: ném `BusinessException`, transaction rollback nên **không dòng nào bị trừ**; Handler quay lại trang phiếu kèm thông báo lỗi cụ thể.",
])
figure("seq_duyet_phieu_xuat.png", "Biểu đồ tuần tự chức năng Duyệt phiếu xuất", 16)

h2("2.2. Thiết kế kiến trúc hệ thống")
h3("2.2.1. Mô hình tổng quan")
para("Hệ thống theo mô hình **MVC render phía server**: trình duyệt gửi request GET (xem trang, lọc dữ liệu) hoặc POST từ form "
     "(thêm, sửa, xóa, duyệt), server trả về trang HTML hoàn chỉnh hoặc chuyển hướng. Server tổ chức theo các lớp:")
bullets([
    "**Routes + Middleware:** `routes/web.php` khai báo toàn bộ route; nhóm `web` lo session, cookie, CSRF; `auth` bắt buộc đăng nhập; `role` kiểm tra vai trò.",
    "**Controllers (11):** nhận request, validate, gọi model / service rồi `return view(...)` hoặc `redirect()->route(...)->with('success', ...)`.",
    "**StockService:** nơi duy nhất được phép thay đổi `Products.Quantity`, đảm bảo mọi thay đổi tồn đều có chứng từ và thẻ kho.",
    "**Exceptions\\Handler:** lỗi nghiệp vụ và lỗi ràng buộc CSDL được chuyển thành thông báo trên trang trước đó.",
    "**Eloquent Models (11)** và **View Blade** (layout chung, mỗi module một thư mục).",
])
figure("kien_truc.png", "Sơ đồ kiến trúc tổng quan hệ thống QLKho2", 15.5)

h3("2.2.2. Cấu trúc controller theo mẫu QLSV")
para("Mọi module danh mục đều viết giống `StudentController` của bài QLSV: route model binding nhận sẵn bản ghi, "
     "`$request->validate()` trước khi ghi, xong việc thì chuyển hướng về danh sách kèm thông báo. Ví dụ module danh mục:")
code(php_block("app/Http/Controllers/CategoryController.php", r"public function store") + "\n\n" +
     php_block("app/Http/Controllers/CategoryController.php", r"public function destroy"),
     "Hàm store và destroy của CategoryController")
para("Các kiểu kết quả controller trả về và cách giao diện hiển thị:")
table(["Tình huống", "Controller / Laravel trả về", "Người dùng thấy"], [
    ["Xem danh sách, chi tiết, form", "`view('x.index', [...])` – HTTP 200", "Trang đã có dữ liệu, phân trang Bootstrap"],
    ["Thêm / sửa / xóa / duyệt thành công", "`redirect()->route(...)->with('success', ...)` – 302", "Thông báo xanh ở đầu trang đích"],
    ["Lỗi validate", "Laravel tự quay lại form – 302, kèm `$errors` và `old()`", "Danh sách lỗi tiếng Việt, ô nhập giữ giá trị cũ"],
    ["Lỗi nghiệp vụ (không đủ tồn, phiếu không còn nháp)", "`BusinessException` → Handler `back()->with('error')`", "Thông báo đỏ ở trang trước"],
    ["Xóa dữ liệu đang được tham chiếu", "Kiểm tra trong `destroy()` hoặc Handler bắt SQL 23000", "Thông báo đỏ, dữ liệu không bị xóa"],
    ["Chưa đăng nhập", "Middleware `auth` – 302 về `/login`", "Trang đăng nhập"],
    ["Sai vai trò", "Middleware `role` – `abort(403)`", "Trang `errors/403` có nút quay lại"],
    ["Không tìm thấy bản ghi", "Route model binding – 404", "Trang 404 mặc định"],
], [4.4, 6, 5.6], cap="Quy ước kết quả trả về của controller", size=10.5)

h3("2.2.3. Danh sách route")
table(["Method", "Đường dẫn", "Quyền", "Mô tả"], [
    ["GET / POST", "/login, /register", "Khách (guest)", "Đăng nhập, đăng ký (role staff)"],
    ["POST, GET / PUT", "/logout, /change-password", "Đã đăng nhập", "Đăng xuất, đổi mật khẩu"],
    ["GET", "/", "Đã đăng nhập", "Trang tổng quan"],
    ["GET", "/categories, /products, /suppliers, /customers (+ /{id})", "Đã đăng nhập", "Danh sách (search, phân trang) và chi tiết"],
    ["GET / POST / PUT / DELETE", "…/create, …/{id}/edit, store, update, destroy", "admin, manager", "Thêm, sửa, xóa danh mục"],
    ["GET", "/stocks, /stocks/{product}", "Đã đăng nhập", "Tồn kho (lọc tồn thấp), thẻ kho 1 sản phẩm"],
    ["Resource", "/imports, /exports", "Đã đăng nhập", "Phiếu nháp (nhân viên chỉ sửa / xóa phiếu của mình)"],
    ["POST", "/{imports|exports}/{id}/approve | cancel", "admin, manager", "Duyệt (cập nhật tồn) hoặc hủy phiếu nháp"],
    ["GET", "/reports, /reports/import-export, stock-card, top-products", "admin, manager", "4 báo cáo; thêm `?export=csv` để tải file"],
    ["Resource", "/users", "admin", "Quản lý người dùng"],
], [2.8, 5.6, 2.6, 5], cap=f"Danh sách route chính ({R} route)", size=10.5)
para("Nhóm route của admin / manager được khai báo **trước** nhóm route xem chung. Lý do: `Route::resource(...)->only(['index', 'show'])` "
     "sinh route `/products/{product}`; nếu khai báo trước thì đường dẫn `/products/create` sẽ bị hiểu là xem sản phẩm có mã \"create\".")
code(between("routes/web.php", r"Route::middleware\('role:admin,manager'\)", r"^\s{4}}\);"),
     "Nhóm route chỉ dành cho Quản trị viên và Quản lý kho")

h3("2.2.4. So sánh với phiên bản API (QLKho bản 1)")
para("Trước đó nhóm đã làm một phiên bản dạng RESTful API. Bản 2 giữ nguyên nghiệp vụ và phân quyền nhưng đơn giản hóa kiến trúc:")
table(["Tiêu chí", "Bản 1 (API)", "Bản 2 (MVC – báo cáo này)"], [
    ["Kết quả trả về", "JSON `{EC, EM, DT}`", "View Blade hoặc redirect kèm thông báo"],
    ["Xác thực", "Sanctum Bearer token lưu ở localStorage", "Session cookie + CSRF token"],
    ["Giao diện", "Blade làm khung, JS `fetch` vẽ dữ liệu (4 file JS dùng chung)", "Blade render sẵn dữ liệu, chỉ còn `confirm()` và `window.print()`"],
    ["Phạm vi kho", "Nhiều kho, có phiếu chuyển kho", "Một kho, tồn ở `Products.Quantity`"],
    ["Xuất file", "SheetJS (Excel), pdfmake (PDF) trên trình duyệt", "CSV sinh phía server, in PDF bằng trình duyệt"],
    ["Form phiếu", "Thêm / bớt dòng bằng JS, tự điền giá", "5 dòng cố định, bỏ trống đơn giá = giá mặc định"],
    ["Số bảng / route", "15 bảng, 65 route API", f"11 bảng, {R} route web"],
], [3.2, 6.2, 6.6], cap="So sánh hai phiên bản", size=10.5)

h2("2.3. Thiết kế cơ sở dữ liệu")
para("Cơ sở dữ liệu gồm **11 bảng nghiệp vụ** (cùng các bảng hệ thống của Laravel như `password_resets`, `failed_jobs`). "
     "Quy ước đặt tên **PascalCase**: tên bảng như `ImportReceipts`, khóa chính `Id`, khóa ngoại dạng `FK_TênBảng`, "
     "thời gian `CreatedAt` / `UpdatedAt` (khai báo hằng `CREATED_AT`, `UPDATED_AT` trong model). Riêng bảng `users` giữ cấu trúc "
     "mặc định của Laravel để dùng được cơ chế đăng nhập có sẵn, chỉ bổ sung `FK_Role`, `Phone`, `IsActive`.")
figure("erd_danh_muc_ton_kho.png", "Sơ đồ quan hệ: người dùng, danh mục, sản phẩm và thẻ kho", 15.5)
figure("erd_phieu.png", "Sơ đồ quan hệ: phiếu nhập, phiếu xuất", 15.5)
table(["Bảng", "Ý nghĩa", "Ghi chú thiết kế"], [
    ["Roles", "Vai trò", "Code: admin / manager / staff"],
    ["users", "Người dùng", "Mặc định Laravel + FK_Role, Phone, IsActive (khóa tài khoản)"],
    ["Categories", "Danh mục sản phẩm", "Name unique; không xóa được khi còn sản phẩm"],
    ["Products", "Sản phẩm", "Code unique, giá nhập, giá bán, **Quantity = tồn hiện tại**, MinStock để cảnh báo tồn thấp"],
    ["Suppliers, Customers", "Nhà cung cấp, khách hàng", "Code unique; không xóa được khi đã có phiếu"],
    ["ImportReceipts / Details", "Phiếu nhập", "Mã PN00001, Status, người lập, người duyệt, TotalAmount"],
    ["ExportReceipts / Details", "Phiếu xuất", "Mã PX00001, giá bán tại thời điểm xuất"],
    ["StockMovements", "Thẻ kho", "Mỗi lần tồn thay đổi: Type, chứng từ (RefType, RefId, RefCode), Quantity ±, BalanceAfter, MovementDate"],
], [4, 3.6, 8.4], cap="Mô tả các bảng trong cơ sở dữ liệu", size=11)
para("**Tồn kho đặt ở đâu?** Vì chỉ có một kho, tồn hiện tại là một cột `Quantity` ngay trong bảng `Products` thay vì một bảng "
     "tồn theo (kho, sản phẩm). Cột này **không có ô nhập** trên form sản phẩm; nó chỉ thay đổi khi một phiếu được duyệt.")
para("**Vì sao vẫn cần bảng StockMovements?** `Products.Quantity` chỉ cho biết tồn ở thời điểm hiện tại. Để trả lời \"tồn đầu tháng là bao nhiêu\", "
     "\"tháng này nhập bao nhiêu, xuất bao nhiêu\" hay \"vì sao số tồn như vậy\", mỗi lần tồn thay đổi được ghi thêm một dòng thẻ kho "
     "kèm số dư sau thay đổi (`BalanceAfter`). Báo cáo Nhập – Xuất – Tồn và Thẻ kho đều tính trực tiếp từ bảng này. Sau khi seed, "
     f"tổng `Quantity` của thẻ kho theo từng sản phẩm khớp với `Products.Quantity` (số sản phẩm lệch: **{data['stockMismatch']}**).")
para("**Chính sách khóa ngoại:** các khóa ngoại tới dữ liệu danh mục dùng `RESTRICT` để không thể xóa một sản phẩm, đối tác hay người dùng "
     "đã phát sinh chứng từ (tránh mất lịch sử); chi tiết phiếu dùng `CASCADE` theo phiếu, nên xóa một phiếu nháp sẽ xóa luôn các dòng của nó.")
code(php_block("database/migrations/2026_10_28_000005_create_products_table.php", r"Schema::create\('Products'"),
     "Migration bảng Products với cột Quantity lưu tồn hiện tại")

h2("2.4. Thiết kế giao diện hệ thống")
para("Mọi trang dùng chung layout `layouts/master.blade.php`: navbar trên cùng (mục Báo cáo chỉ hiện với Quản lý kho / Quản trị viên, "
     "mục Người dùng chỉ hiện với Quản trị viên), tên và vai trò người dùng kèm menu Đổi mật khẩu / Đăng xuất, khối thông báo "
     "thành công / lỗi. Mỗi module có bốn trang theo mẫu QLSV: danh sách (bảng + tìm kiếm + phân trang), thêm, sửa, xem chi tiết. "
     "Các ảnh dưới đây chụp từ hệ thống đang chạy với dữ liệu mẫu.")
figure("ui_dang_nhap.png", "Trang đăng nhập", 13)
figure("ui_tong_quan.png", "Trang tổng quan (tài khoản Quản trị viên)", 15.5)
figure("ui_san_pham.png", "Danh sách sản phẩm: tìm kiếm, lọc danh mục, nút Xem / Sửa / Xóa", 15.5)
figure("ui_form_phieu_xuat.png", "Form lập phiếu xuất 5 dòng cố định (tài khoản Nhân viên kho)", 15.5)
figure("ui_phieu_staff.png", "Chi tiết phiếu xuất nháp do người khác lập – Nhân viên kho chỉ được xem và in", 15.5)
figure("ui_phieu_manager.png", "Cùng phiếu đó với tài khoản Quản lý kho: có nút Sửa, Xóa, Duyệt, Hủy", 15.5)
figure("ui_ton_kho.png", "Tồn kho, lọc các sản phẩm dưới mức tồn tối thiểu", 15.5)
figure("ui_bao_cao_nxt.png", "Báo cáo Nhập – Xuất – Tồn với nút Xuất CSV và In / Lưu PDF", 15.5)
figure("ui_403.png", "Nhân viên kho gõ thẳng đường dẫn /reports: trang 403", 13)

# ================================================================== CHƯƠNG 3
h1("3. Các tính năng nổi bật")
h2("3.1. Bảo mật")
h3("3.1.1. Chống tấn công SQL Injection")
para("SQL Injection xảy ra khi dữ liệu người dùng nhập được ghép thẳng vào câu SQL. Trong QLKho2, toàn bộ truy vấn đi qua "
     "**Eloquent ORM** hoặc **Query Builder**, vốn dùng prepared statement: giá trị người dùng luôn được gửi dưới dạng tham số "
     "ràng buộc (binding). Ngay cả truy vấn báo cáo phải viết SQL thô cũng truyền tham số qua mảng binding:")
code(between("app/Http/Controllers/ReportController.php", r"\$rows = DB::table\('StockMovements as m'\)", r"\[\$from, \$from, \$from\]\)"),
     "Truy vấn báo cáo Nhập – Xuất – Tồn dùng tham số ràng buộc")
para("Ba dấu `?` được thay bằng giá trị `$from` an toàn ở tầng PDO; `$from` cũng đã qua rule `date` trong `dateRange()`. "
     "Các ô tìm kiếm (`?search=`) đều đi qua `where(..., 'like', ...)` có binding.")

h3("3.1.2. Chống tấn công XSS")
para("Toàn bộ dữ liệu được hiển thị bằng cú pháp `{{ }}` của Blade, vốn tự động gọi `htmlspecialchars`. Một khách hàng có tên "
     "`<script>alert(1)</script>` chỉ hiện ra đúng dòng chữ đó. Cú pháp không escape `{!! !!}` chỉ được dùng cho "
     "`$paginator->links()` – HTML do chính Laravel sinh ra. Hộp xác nhận xóa dùng câu chữ cố định, không chèn dữ liệu người dùng vào JavaScript.")
code(lines_from("resources/views/customers/index.blade.php", r"@foreach\(\$customers as \$row\)", 7),
     "Hiển thị dữ liệu bằng {{ }} trong view danh sách khách hàng")

h3("3.1.3. Chống tấn công Authorization Bypass")
para("Ẩn nút trên giao diện là chưa đủ, vì người dùng có thể gõ thẳng đường dẫn hoặc tự gửi form. QLKho2 kiểm tra quyền ở **hai lớp phía server**:")
bullets([
    "**Theo vai trò:** middleware `CheckRole` (đăng ký tên `role` trong `app/Http/Kernel.php`) bọc các nhóm route quản trị. Nhân viên mở "
    "`/reports`, `/users` hay `/products/create` đều nhận trang 403 dù biết đường dẫn.",
    "**Theo chủ sở hữu dữ liệu:** với phiếu, hàm `canEdit()` chỉ cho sửa / xóa phiếu còn nháp, và Nhân viên chỉ được làm với phiếu có `FK_CreatedBy` là chính mình.",
])
code(php_block("app/Http/Middleware/CheckRole.php", r"public function handle"), "Middleware CheckRole kiểm tra vai trò")
code(php_block("app/Http/Controllers/ImportReceiptController.php", r"private function canEdit", include_doc=True),
     "Kiểm tra trạng thái và chủ sở hữu phiếu trước khi sửa / xóa")

h3("3.1.4. Đăng nhập, phiên làm việc và CSRF")
bullets([
    "**Mật khẩu:** lưu dạng băm bcrypt (`Hash::make`), kiểm tra qua `Auth::attempt`; tài khoản `IsActive = false` bị đăng xuất ngay sau khi xác thực.",
    "**Session fixation:** sau khi đăng nhập gọi `session()->regenerate()`; khi đăng xuất gọi `invalidate()` và `regenerateToken()`.",
    "**CSRF:** mọi form POST / PUT / DELETE có `@csrf`; middleware `VerifyCsrfToken` trong nhóm `web` từ chối request thiếu hoặc sai token (419). "
    "Đăng xuất cũng là form POST để trang lạ không thể đăng xuất người dùng bằng một đường link.",
    "**Chính mình:** Quản trị viên không thể tự khóa, tự đổi quyền hay tự xóa tài khoản của mình.",
])
code(php_block("app/Http/Controllers/AuthController.php", r"public function login"), "Hàm login trong AuthController")

h2("3.2. Nhất quán tồn kho với transaction và khóa dòng")
para("Đây là phần nhóm chú trọng nhất. Giả sử hai quản lý cùng duyệt hai phiếu xuất cho cùng một mặt hàng đang còn 5 cái, mỗi phiếu xuất 4 cái. "
     "Nếu cả hai cùng đọc thấy \"còn 5\" rồi cùng trừ, tồn sẽ thành số âm. `StockService` xử lý bằng cách:")
bullets([
    "Bọc toàn bộ việc duyệt trong `DB::transaction()`; bất kỳ dòng nào lỗi thì mọi thay đổi trước đó đều được rollback.",
    "Khóa phiếu (`lockDraft`) và khóa dòng sản phẩm (`lockForUpdate`) để request thứ hai phải chờ request thứ nhất hoàn tất rồi đọc số tồn mới.",
    "Kiểm tra số tồn sau thay đổi không âm; nếu âm thì ném `BusinessException` với thông báo nêu rõ còn bao nhiêu, cần bao nhiêu.",
    "Mỗi thay đổi đều ghi một dòng `StockMovements` với số dư sau thay đổi.",
])
code(php_block("app/Services/StockService.php", r"public function changeStock"), "Hàm changeStock trong StockService")
code(php_block("app/Services/StockService.php", r"private function lockDraft"), "Khóa phiếu và kiểm tra trạng thái nháp")

h2("3.3. Quy trình lập – duyệt phiếu với form không cần JavaScript")
para("Form phiếu có sẵn **5 dòng sản phẩm** (`details[0..4][FK_Product | Quantity | Price]`), dropdown sản phẩm ghi sẵn giá nhập, "
     "riêng phiếu xuất ghi thêm số tồn hiện có. Trang sửa hiện các dòng đã lưu và bù thêm dòng trống. Phía server, hàm `validated()` "
     "bỏ các dòng chưa chọn sản phẩm rồi mới validate, và điền giá mặc định cho các dòng để trống đơn giá – nhờ vậy không cần JavaScript "
     "để thêm dòng hay tự điền giá như bản API.")
code(php_block("app/Http/Controllers/ImportReceiptController.php", r"private function validated", include_doc=True),
     "Lọc dòng trống, validate và điền giá mặc định cho phiếu nhập")
para("`StockService::saveImport / saveExport` lưu phiếu nháp kèm chi tiết (tự sinh mã PN / PX, tính thành tiền, tổng tiền); "
     "`approveImport / approveExport` cập nhật tồn; `cancel` và `deleteDraft` chỉ áp dụng cho phiếu nháp. "
     "Trên trang chi tiết phiếu, nút Duyệt / Hủy chỉ hiện với Quản lý kho, Quản trị viên khi phiếu còn nháp.")
code(php_block("app/Services/StockService.php", r"public function approveExport"), "Duyệt phiếu xuất: trừ tồn từng dòng trong một transaction")

h2("3.4. Xử lý lỗi và thông báo thống nhất")
para("Controller không tự bắt lỗi nghiệp vụ. Nhóm đăng ký hai `renderable` trong `app/Exceptions/Handler.php`: lỗi nghiệp vụ "
     "(`BusinessException`) và lỗi vi phạm khóa ngoại / unique (mã SQL 23000) đều được chuyển thành `back()->withInput()->with('error', ...)` – "
     "người dùng quay lại đúng trang vừa thao tác, dữ liệu đã nhập vẫn còn và thấy thông báo đỏ.")
code(between("app/Exceptions/Handler.php", r"renderable\(function \(BusinessException", r"^\s{8}}\);\s*$") + "\n\n" +
     between("app/Exceptions/Handler.php", r"renderable\(function \(QueryException", r"^\s{8}}\);\s*$"),
     "Chuyển lỗi nghiệp vụ và lỗi ràng buộc CSDL thành thông báo trên trang")
para("Layout chung hiển thị ba loại thông báo ở cùng một chỗ: `session('success')`, `session('error')` và danh sách `$errors` của validate. "
     "Thông báo validate là tiếng Việt nhờ file `lang/vi/validation.php` (locale `vi`) kèm tên trường thân thiện "
     "(ví dụ \"Vui lòng nhập nhà cung cấp.\" thay vì \"The FK Supplier field is required\").")
code(lines_from("resources/views/layouts/master.blade.php", r"Session::get\('success'\)", 15), "Khối thông báo trong layouts/master.blade.php")

h2("3.5. Trang tổng quan và báo cáo")
para("`DashboardController` tổng hợp trong một request: giá trị tồn kho (Σ số lượng × giá nhập), số phiếu chờ duyệt, giá trị và số lượng "
     "nhập/xuất 6 tháng, tồn theo danh mục, top 5 sản phẩm xuất nhiều trong 30 ngày, danh sách tồn dưới mức tối thiểu và phiếu gần đây – "
     "tất cả hiển thị dạng bảng. `ReportController` cung cấp 4 báo cáo, bộ lọc là form GET nên đường dẫn có thể lưu lại hoặc gửi cho người khác:")
table(["Báo cáo", "Tham số lọc", "Cách tính"], [
    ["Tồn kho hiện tại", "Danh mục, chỉ hàng tồn thấp", "Products × Categories, giá trị = số lượng × giá nhập"],
    ["Nhập – Xuất – Tồn", "Từ ngày, đến ngày, danh mục", "Từ thẻ kho: tồn đầu = Σ biến động trước kỳ; nhập / xuất = Σ trong kỳ; tồn cuối = Σ đến cuối kỳ"],
    ["Thẻ kho", "Sản phẩm, khoảng ngày", "Tồn đầu kỳ + từng chứng từ theo thời gian kèm số dư lũy kế"],
    ["Top sản phẩm", "Nhập / xuất, khoảng ngày, số dòng", "Σ số lượng, giá trị trên các phiếu đã duyệt, sắp xếp giảm dần"],
], [3.4, 4.6, 8], cap="Các báo cáo của hệ thống")
para("**Tải CSV và in PDF:** nút \"Xuất CSV\" mở lại đúng báo cáo đang xem với tham số `export=csv`; controller trả file qua `streamDownload`, "
     "ghi BOM UTF-8 ở đầu để Excel hiển thị đúng tiếng Việt và thêm dòng tổng cộng. Nút \"In / Lưu PDF\" gọi `window.print()`; "
     "CSS `@media print` trong layout ẩn navbar, nút bấm và phân trang để bản in chỉ còn tiêu đề và bảng số liệu. "
     "Cách này không cần cài thêm thư viện nào – phù hợp với môi trường PHP 8.0 không cài được các gói xuất file (mục 4.1).")
code(php_block("app/Http/Controllers/ReportController.php", r"private function csv", include_doc=True), "Hàm csv() tải báo cáo dạng CSV")

# ================================================================== CHƯƠNG 4
h1("4. Triển khai")
h2("4.1. Môi trường triển khai")
para("Hệ thống được triển khai và chạy thử trên máy cá nhân với **XAMPP**: PHP 8.0.30, MariaDB 10.4, Composer 2. "
     "Phiên bản PHP 8.0 quyết định nhóm dùng **Laravel 9** (Laravel 10 trở lên yêu cầu PHP ≥ 8.1). Ứng dụng chạy bằng "
     "`php artisan serve --port=8002` tại `http://127.0.0.1:8002`; cấu hình CSDL trong `.env` (`DB_DATABASE=qlkho2`), "
     "CSDL kiểm thử riêng `qlkho2_test` khai báo trong `phpunit.xml`.")
para("**Khó khăn gặp phải và cách xử lý:**")
bullets([
    "Composer bản mới chặn cài Laravel 9 và thư viện xuất PDF vì đã có cảnh báo bảo mật (hết hạn hỗ trợ). Nhóm dùng lại bộ thư viện "
    "Laravel 9.52.22 đã chạy ổn định từ dự án trước, và chọn CSV + in bằng trình duyệt để không phụ thuộc thư viện ngoài.",
    "Máy có hai máy chủ CSDL cùng dùng cổng 3306 (MySQL 9.6 cài riêng và MariaDB của XAMPP), gây lỗi \"Access denied\". "
    "Nhóm thống nhất tắt dịch vụ MySQL 9.6 và dùng MariaDB của XAMPP.",
    "Route `/products/create` bị route xem chi tiết bắt mất khi tách quyền xem / sửa ra hai nhóm; giải quyết bằng cách khai báo nhóm quyền cao trước (mục 2.2.3).",
    "Cấu hình thêm: múi giờ `Asia/Ho_Chi_Minh`, locale `vi` kèm file thông báo validate tiếng Việt, Faker `vi_VN`, phân trang Bootstrap 5.",
])

h2("4.2. Migration, Factory và Seeder")
para("Toàn bộ cấu trúc CSDL được tạo bằng migration, sắp xếp theo thứ tự phụ thuộc (bảng cha trước, bảng chi tiết sau). "
     "Dữ liệu mẫu tạo bằng lệnh `php artisan migrate:fresh --seed` theo chuỗi seeder:")
table(["Seeder", "Dữ liệu tạo ra"], [
    ["RoleSeeder", "3 vai trò: admin, manager, staff"],
    ["UserSeeder", "3 tài khoản mẫu + 2 quản lý + 5 nhân viên sinh bằng UserFactory"],
    ["CategorySeeder", "6 danh mục sản phẩm cố định"],
    ["PartnerSeeder", "10 nhà cung cấp, 30 khách hàng (SupplierFactory, CustomerFactory, Faker vi_VN)"],
    ["ProductSeeder", "43 sản phẩm thật (iPhone, MacBook, màn hình Dell...) với giá nhập, giá bán; tồn ban đầu 0"],
    ["ReceiptSeeder", "Mô phỏng 6 tháng hoạt động: nhập tồn đầu kỳ, mỗi ngày phát sinh phiếu nhập / xuất ngẫu nhiên, "
                      "duyệt qua StockService theo đúng thứ tự thời gian; cuối cùng tạo vài phiếu chờ duyệt và một phiếu đã hủy"],
], [3.6, 12.4], cap="Chuỗi seeder sinh dữ liệu mẫu")
para("Điểm quan trọng: `ReceiptSeeder` **không ghi thẳng** vào `Products.Quantity` mà gọi chính `StockService` mà controller dùng. "
     "Vì vậy dữ liệu mẫu tuân thủ mọi quy tắc nghiệp vụ (không tồn âm, thẻ kho khớp tồn) và đồng thời là một bài kiểm thử lớn cho service.")
code(php_block("database/seeders/DatabaseSeeder.php", r"public function run"), "DatabaseSeeder gọi các seeder theo thứ tự")
table(["Bảng", "Số dòng", "Bảng", "Số dòng"], [
    ["users", vn(C["users"]), "ImportReceipts", vn(C["ImportReceipts"])],
    ["Categories", vn(C["Categories"]), "ImportReceiptDetails", vn(C["ImportReceiptDetails"])],
    ["Products", vn(C["Products"]), "ExportReceipts", vn(C["ExportReceipts"])],
    ["Suppliers / Customers", f"{C['Suppliers']} / {C['Customers']}", "ExportReceiptDetails", vn(C["ExportReceiptDetails"])],
    ["Roles", vn(C["Roles"]), "StockMovements (thẻ kho)", vn(C["StockMovements"])],
], [4.4, 3.6, 4.4, 3.6], cap="Số lượng bản ghi sau khi seed (tại thời điểm viết báo cáo)", center_cols=(1, 3))

h2("4.3. Kiểm thử tự động")
para(f"Nhóm viết {N_TESTS} feature test trong `tests/Feature/WebFlowTest.php`. Mỗi test chạy trên CSDL `qlkho2_test` được làm mới bằng trait "
     "`RefreshDatabase`, đăng nhập giả lập bằng `actingAs()` và gửi request thật tới các route web (`get`, `post`, `delete`), rồi kiểm tra "
     "mã HTTP, chuyển hướng, thông báo trong session lẫn dữ liệu trong CSDL.")
table(["#", "Ca kiểm thử", "Kết quả mong đợi"], [
    ["1", "Khách vào trang chủ; đăng nhập đúng", "Chuyển về /login; đăng nhập xong về / và đã xác thực"],
    ["2", "Tài khoản bị khóa đăng nhập", "Có thông báo lỗi, vẫn là khách"],
    ["3", "Phân quyền theo vai trò", "Nhân viên xem /categories được, /categories/create và /reports bị 403; quản lý vào /reports được, /users bị 403; admin vào /users được"],
    ["4", "Phiếu nhập → duyệt → phiếu xuất vượt tồn", "Bỏ qua dòng trống, đơn giá trống lấy giá nhập (tổng 1.000.000); nhân viên duyệt bị 403; quản lý duyệt → tồn = 10, có 1 dòng thẻ kho; duyệt phiếu xuất 15 bị báo lỗi, tồn giữ nguyên 10"],
    ["5", "Nhân viên sửa / xóa phiếu người khác", "Bị từ chối kèm thông báo, phiếu còn nguyên; quản lý xóa được"],
    ["6", "Xóa danh mục còn sản phẩm", "Báo lỗi, danh mục không bị xóa"],
    ["7", "Mọi trang render được", "37 trang (danh sách, form, chi tiết, báo cáo) trả 200 với admin; login / register trả 200 sau khi đăng xuất"],
    ["8", "Tải CSV báo cáo", "Content-Type text/csv, có tiêu đề cột tiếng Việt"],
], [1, 4.6, 10.4], cap="Các ca kiểm thử tính năng", center_cols=(0,), size=11)
figure("chart_ket_qua_test.png", "Kết quả chạy kiểm thử bằng PHPUnit", 15)
para("Ngoài kiểm thử tự động, nhóm chạy thử trên server thật với cả ba vai trò: menu của Nhân viên không có Báo cáo / Người dùng, "
     "gõ thẳng đường dẫn thì gặp trang 403; Nhân viên lập phiếu nhập 2 dòng (một dòng bỏ trống đơn giá) rồi Quản lý duyệt, tồn hai sản phẩm "
     "tăng đúng 110 → 117 và 158 → 161; duyệt phiếu xuất 99.999 cái báo \"... không đủ tồn (còn 117, cần 99999)\" và tồn không đổi; "
     "gửi form phiếu rỗng hiện \"Vui lòng nhập nhà cung cấp.\", \"Phiếu phải có ít nhất 1 sản phẩm\"; file CSV mở bằng Excel hiển thị đúng tiếng Việt. "
     "Các phiếu chạy thử sau đó được gỡ khỏi dữ liệu mẫu để số liệu trong báo cáo này không bị ảnh hưởng.")

# ================================================================== CHƯƠNG 5
h1("5. Kết quả thực hiện")
h2("5.1. Các yêu cầu chức năng đã hoàn thiện")
para("Hệ thống đã hoàn thiện các nghiệp vụ cốt lõi cho cả ba nhóm người dùng.")
para("**Về phía Nhân viên kho:**", keep_next=True)
table(["Chức năng", "Trạng thái", "Chi tiết triển khai"], [
    ["Đăng ký / Đăng nhập", "Hoàn thành", "Session, ghi nhớ đăng nhập, đổi mật khẩu, tài khoản bị khóa không đăng nhập được"],
    ["Tra cứu", "Hoàn thành", "Sản phẩm, danh mục, đối tác: tìm kiếm, lọc theo danh mục, phân trang, trang chi tiết"],
    ["Tồn kho", "Hoàn thành", "Tồn từng sản phẩm, lọc hàng dưới mức tối thiểu, tổng số lượng / giá trị, thẻ kho từng mặt hàng"],
    ["Lập phiếu", "Hoàn thành", "Phiếu nhập / xuất 5 dòng, giá mặc định, hiển thị tồn hiện có, in phiếu"],
    ["Tổng quan", "Hoàn thành", "Thẻ số liệu, bảng nhập / xuất theo tháng, cảnh báo tồn thấp, phiếu mới nhất"],
], [3.4, 2.4, 10.2], cap="Chức năng phân hệ Nhân viên kho", center_cols=(1,))
para("**Về phía Quản lý kho và Quản trị viên:**")
bullets([
    "**Quản lý kho:** duyệt / hủy phiếu có xác nhận; thêm, sửa, xóa danh mục, sản phẩm, nhà cung cấp, khách hàng; "
    "chặn xóa dữ liệu đã phát sinh chứng từ; 4 báo cáo có tải CSV và in PDF.",
    "**Quản trị viên:** quản lý người dùng, gán vai trò, khóa / mở tài khoản, lọc theo vai trò.",
])
para(f"Với dữ liệu mô phỏng, tại thời điểm viết báo cáo hệ thống quản lý **{T['Products']} sản phẩm**, "
     f"tổng **{vn(T['TotalQuantity'])} đơn vị** hàng tồn trị giá khoảng **{vn(T['InventoryValue'] / 1e9, 1)} tỷ đồng**, "
     f"**{T['LowStock']} sản phẩm** dưới mức tồn tối thiểu và **{P['Imports'] + P['Exports']} phiếu chờ duyệt**. "
     "Các biểu đồ dưới đây được vẽ từ chính dữ liệu đó (trên giao diện, các số liệu này hiển thị dạng bảng ở trang tổng quan).")
figure("chart_nhap_xuat_thang.png", "Giá trị nhập / xuất theo tháng (phiếu đã duyệt)", 15.5)
para("Tháng đầu tiên có giá trị nhập rất lớn vì bao gồm phiếu nhập tồn đầu kỳ; các tháng sau giá trị nhập và xuất xấp xỉ nhau, "
     "phản ánh hoạt động bổ sung hàng theo lượng bán ra.")
figure("chart_ton_theo_loai.png", "Cơ cấu giá trị tồn kho theo danh mục sản phẩm", 12)
figure("chart_top_xuat.png", "Top 5 sản phẩm xuất nhiều nhất 30 ngày gần nhất", 14.5)
figure("chart_trang_thai_phieu.png", "Số phiếu theo loại và trạng thái", 14.5)

h2("5.2. Các yêu cầu phi chức năng đã hoàn thiện")
bullets([
    "**Toàn vẹn dữ liệu:** transaction + khóa dòng khi thay đổi tồn; ràng buộc unique, khóa ngoại RESTRICT / CASCADE; thẻ kho khớp với tồn.",
    "**Bảo mật:** phân quyền 2 lớp (vai trò + chủ sở hữu), chống SQL Injection, XSS, CSRF, session fixation, mật khẩu băm bcrypt.",
    "**Đơn giản, dễ đọc:** cấu trúc giống bài QLSV, mỗi module đọc riêng được; không cần build frontend, không có JavaScript nghiệp vụ.",
    "**Thông báo thống nhất:** thành công, lỗi nghiệp vụ và lỗi validate hiển thị cùng một chỗ trên layout, tiếng Việt.",
    "**Tái tạo môi trường:** một lệnh `migrate:fresh --seed` dựng lại toàn bộ CSDL và dữ liệu mẫu; một lệnh `php artisan test` kiểm tra lại các luồng chính.",
    "**Giao diện:** Bootstrap 5, navbar thu gọn trên màn hình nhỏ, xác nhận trước thao tác không hoàn tác, bản in gọn.",
])

# ================================================================== CHƯƠNG 6
h1("6. Tổng kết")
h2("6.1. Đánh giá đóng góp các thành viên")
table(["Tên thành viên", "MSSV", "Đóng góp", "Đánh giá"], [
    ["[..........]", "[........]", "• [Ví dụ: Thiết kế CSDL, migration, model]\n• [....]", "[........]"],
    ["[..........]", "[........]", "• [Ví dụ: StockService, phiếu nhập / xuất, kiểm thử]\n• [....]", "[........]"],
    ["[..........]", "[........]", "• [Ví dụ: Giao diện Blade, CRUD danh mục]\n• [....]", "[........]"],
    ["[..........]", "[........]", "• [Ví dụ: Tổng quan, báo cáo, CSV, viết báo cáo]\n• [....]", "[........]"],
], [3.6, 2.4, 7.2, 2.8], cap="Bảng phân công nhiệm vụ và đánh giá mức độ hoàn thành")

h2("6.2. Ưu và nhược điểm")
h3("6.2.1. Ưu điểm")
bullets([
    "**Nghiệp vụ kho chặt chẽ:** mọi thay đổi tồn đều qua chứng từ có người duyệt, có thẻ kho truy vết, không thể xuất vượt tồn kể cả khi thao tác đồng thời.",
    "**Cấu trúc quen thuộc, dễ bảo trì:** theo đúng mẫu MVC đã học; thêm một danh mục mới chỉ cần một controller resource và bốn view.",
    "**Phân quyền thực sự ở server:** không phụ thuộc vào việc ẩn nút trên giao diện.",
    "**Gần như không cần JavaScript:** trang chạy được cả khi JS bị tắt (trừ hộp xác nhận), không có lỗi do lệch dữ liệu giữa trình duyệt và server.",
    "**Dữ liệu mẫu sát thực tế** và **có kiểm thử tự động** cho các luồng quan trọng nhất.",
])
h3("6.2.2. Nhược điểm")
bullets([
    "**Phiên bản nền tảng cũ:** do XAMPP dùng PHP 8.0 nên phải dùng Laravel 9 – phiên bản đã hết hỗ trợ bảo mật.",
    "**Form phiếu cố định 5 dòng:** phiếu nhiều mặt hàng hơn phải lưu rồi sửa để có thêm dòng; chưa tự điền giá ngay khi chọn sản phẩm.",
    "**Chỉ một kho:** chưa hỗ trợ nhiều chi nhánh và chuyển kho như bản API.",
    "**Chưa giới hạn số lần đăng nhập sai** (rate limit cho trang đăng nhập); khóa tài khoản không đăng xuất ngay phiên đang mở của người đó.",
    "**Xuất file đơn giản:** CSV không có định dạng, PDF phụ thuộc chức năng in của trình duyệt; chưa có biểu đồ trên trang tổng quan.",
    "**Chưa có:** quên mật khẩu qua email, ảnh sản phẩm, mã vạch, kiểm kê, nhiều đơn vị tính, giá vốn bình quân.",
])
h2("6.3. Kiến thức đã học được")
bullets([
    "**Laravel MVC:** resource route, route model binding, thứ tự khai báo route, middleware tùy biến, Blade layout / partial, flash session, `old()`, phân trang.",
    "**Validate:** validate mảng lồng nhau (`details.*`), tiền xử lý dữ liệu trước khi validate, thông báo tiếng Việt qua file ngôn ngữ.",
    "**Cơ sở dữ liệu:** transaction, khóa bi quan (`SELECT ... FOR UPDATE`), thiết kế bảng thẻ kho để tính báo cáo theo kỳ.",
    "**Bảo mật web:** xác thực bằng session, CSRF, session fixation, phân quyền RBAC kết hợp kiểm tra chủ sở hữu, phòng chống SQLi / XSS.",
    "**Kiểm thử:** viết feature test cho route web với CSDL riêng; dùng dữ liệu seed để kiểm chứng tính nhất quán.",
    "**So sánh kiến trúc:** cùng một nghiệp vụ làm theo hai cách (API + JS và MVC render phía server), hiểu ưu nhược điểm của từng cách.",
])
h2("6.4. Hướng phát triển tương lai")
bullets([
    "Nâng cấp lên PHP 8.2+ và Laravel 11/12; xuất Excel có định dạng và PDF phía server.",
    "Thêm rate limit cho đăng nhập (`throttle`) và kiểm tra `IsActive` ở mỗi request để khóa tài khoản có hiệu lực ngay.",
    "Hỗ trợ nhiều kho và phiếu chuyển kho; kiểm kê, quét mã vạch / QR, quản lý lô và hạn sử dụng.",
    "Tính giá vốn (bình quân gia quyền / FIFO) và lãi gộp theo sản phẩm; thêm biểu đồ vào trang tổng quan.",
    "Tăng độ bao phủ kiểm thử, thiết lập CI chạy test tự động.",
])

# ================================================================== TÀI LIỆU THAM KHẢO
h1("Tài liệu tham khảo")
for ref in (
    "Laravel 9.x Documentation – https://laravel.com/docs/9.x",
    "Laravel Authentication – https://laravel.com/docs/9.x/authentication",
    "Laravel Controllers (Resource Controllers) – https://laravel.com/docs/9.x/controllers",
    "Laravel Database: Migrations, Seeding, Eloquent – https://laravel.com/docs/9.x/eloquent",
    "MySQL 8.0 Reference Manual – InnoDB Locking Reads (SELECT ... FOR UPDATE)",
    "Bootstrap 5.3 Documentation – https://getbootstrap.com/docs/5.3",
    "OWASP Top 10 – https://owasp.org/www-project-top-ten",
    "OWASP Cross-Site Request Forgery Prevention Cheat Sheet – https://cheatsheetseries.owasp.org",
):
    doc.add_paragraph(style="List Number").add_run(ref)
for p in doc.paragraphs[-8:]:
    for r in p.runs:
        set_run_font(r, size=12)

# ================================================================== PHỤ LỤC
h1("Phụ lục")
h2("A. Hướng dẫn cài đặt và chạy")
for i, step in enumerate((
    "Cài XAMPP (PHP 8.0, MariaDB). Bật MySQL trong XAMPP Control Panel (tắt các dịch vụ MySQL khác đang chiếm cổng 3306).",
    "Tạo hai CSDL `qlkho2` và `qlkho2_test` (utf8mb4_unicode_ci).",
    "Trong thư mục dự án: kiểm tra `.env` (`DB_DATABASE=qlkho2`, `DB_USERNAME`, `DB_PASSWORD`).",
    "Tạo bảng và dữ liệu mẫu: `php artisan migrate:fresh --seed`.",
    "Chạy ứng dụng: `php artisan serve --port=8002`, mở `http://127.0.0.1:8002`.",
    "Chạy kiểm thử: `php artisan test`.",
), 1):
    p = para(f"**Bước {i}.** {step}", after=3)
    p.paragraph_format.left_indent = Cm(0.5)
h2("B. Tài khoản mẫu")
table(["Email", "Mật khẩu", "Vai trò"], [
    ["admin@qlkho.test", "password", "Quản trị viên"],
    ["manager@qlkho.test", "password", "Quản lý kho"],
    ["staff@qlkho.test", "password", "Nhân viên kho"],
], [6, 4, 6], cap="Tài khoản dùng để trình diễn")
h2("C. Cấu trúc thư mục chính")
code("""app/
  Exceptions/Handler.php, BusinessException.php
  Http/Controllers/          11 controller trả view / redirect
  Http/Middleware/CheckRole.php
  Models/                    11 model (PascalCase, Id, FK_xxx)
  Services/StockService.php  nghiệp vụ tồn kho
database/
  migrations/  factories/  seeders/
lang/vi/validation.php       thông báo validate tiếng Việt
resources/views/
  layouts/master, auth  ·  partials/status  ·  errors/403  ·  dashboard
  auth  ·  stocks  ·  imports  ·  exports  ·  products  ·  categories
  suppliers  ·  customers  ·  reports  ·  users   (index, create, edit, show)
routes/web.php               toàn bộ route (api.php để trống)
tests/Feature/WebFlowTest.php
docs/MODULES.md  ·  docs/report/ (báo cáo, hình, script sinh báo cáo)""", "Cấu trúc thư mục của dự án projectQLKho2")

os.makedirs(os.path.dirname(OUT), exist_ok=True)
doc.save(OUT)
print("saved", OUT)
