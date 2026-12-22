"""Hàm định dạng Word dùng chung, chép từ build_report.py, gói trong lớp Kit."""
import os
import re
import unicodedata

from docx import Document
from docx.enum.table import WD_TABLE_ALIGNMENT, WD_CELL_VERTICAL_ALIGNMENT
from docx.enum.text import WD_ALIGN_PARAGRAPH, WD_TAB_ALIGNMENT
from docx.image.image import Image
from docx.oxml import OxmlElement
from docx.oxml.ns import qn
from docx.shared import Cm, Pt, RGBColor, Twips

FONT = "Times New Roman"
CODE_FONT = "Consolas"
TEXT_WIDTH_CM = 16
MAX_FIGURE_HEIGHT_CM = 21
INLINE = r"(\*\*[^*]+\*\*|`[^`]+`)"  # cú pháp trong dòng mà add_rich hiểu
SEQ_ID = {"Mã nguồn": "MaNguon"}  # tên nhãn SEQ của Word không được chứa dấu cách
SHORT_CODE_LINES = 15  # khung mã không đánh số, tối đa chừng này dòng, thì không cắt trang
CELL_PADDING_CM = 0.5  # lề trái phải của ô (0.38) và một chút dự phòng
# bề rộng ký tự Times New Roman theo em; chữ có dấu tính như chữ gốc, chữ không có trong bảng là 0.5
TIMES_EM = {**dict.fromkeys("ijlt", .278), **dict.fromkeys("fr-()", .333), **dict.fromkeys("acez", .444),
            **dict.fromkeys("ABCDEGHKNOQRUVXY", .72), **dict.fromkeys("FPS", .556), **dict.fromkeys("LTZ", .611),
            **dict.fromkeys(" .,", .25), **dict.fromkeys(":;/", .278), "s": .389, "m": .778, "w": .722,
            "I": .333, "J": .389, "M": .889, "W": .944}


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


def add_rich(p, text, bold=False, italic=False, size=None):
    """**đậm** và `code` trong chuỗi."""
    for part in re.split(INLINE, text):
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


def word_width_cm(text, size=11.5, bold=False, soft=False):
    """Ước lượng bề rộng từ (không chứa dấu cách) dài nhất trong chuỗi Markdown;
    soft=True thì tính từng đoạn giữa các chỗ được phép ngắt: sau '-', '_', '.', '/'."""
    breaks = "-_./" if soft else ""
    widest = width = 0
    for part in re.split(INLINE, text):
        code, strong = part.startswith("`"), part.startswith("**")
        if code:
            part = part[1:-1]
        elif strong:
            part = part[2:-2]
        for ch in part:
            if ch.isspace():
                width = 0
                continue
            if code:
                em = .55 * (size - 2)
            else:
                base = "d" if ch in "đĐ" else unicodedata.normalize("NFD", ch)[0]
                em = TIMES_EM.get(base, .5) * size * (1.07 if bold or strong else 1)
            width += em * 2.54 / 72
            widest = max(widest, width)
            if ch in breaks:
                width = 0
    return widest


def align_left_if_stretched(p, text):
    """Căn đều làm giãn chữ ở đoạn có thông báo lỗi hoặc tên dài không ngắt được: căn trái."""
    if re.match(r"[`*]*Msg ", text) or any(len(code) >= 20 for code in re.findall(r"`([^`]+)`", text)):
        p.alignment = WD_ALIGN_PARAGRAPH.LEFT


def keep_hyphens(cell):
    """Đổi '-' thành gạch nối không ngắt của Word, để từ như 800-162 không bị tách hai dòng."""
    for t in list(cell._tc.iter(qn("w:t"))):
        first, *rest = (t.text or "").split("-")
        if not rest:
            continue
        t.text = first
        t.set(qn("xml:space"), "preserve")
        last = t
        for piece in rest:
            hyphen, text = OxmlElement("w:noBreakHyphen"), OxmlElement("w:t")
            text.text = piece
            text.set(qn("xml:space"), "preserve")
            last.addnext(hyphen)
            hyphen.addnext(text)
            last = text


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


class Kit:
    """Một tài liệu Word đang dựng; hình được lấy từ img_dir."""

    def __init__(self, img_dir):
        self.doc = Document()
        self.img_dir = img_dir

    def setup_styles(self):
        doc = self.doc
        normal = doc.styles["Normal"]
        style_font(normal, size=13)
        pf = normal.paragraph_format
        pf.line_spacing = 1.3
        pf.space_after = Pt(6)
        pf.alignment = WD_ALIGN_PARAGRAPH.JUSTIFY

        for name, size, before, after, italic in (("Heading 1", 16, 0, 12, False), ("Heading 2", 14, 12, 6, False),
                                                  ("Heading 3", 13, 8, 4, True), ("Heading 4", 13, 6, 3, False)):
            st = doc.styles[name]
            style_font(st, size=size, bold=True, italic=italic)
            st.paragraph_format.space_before = Pt(before)
            st.paragraph_format.space_after = Pt(after)
            st.paragraph_format.keep_with_next = True
            st.paragraph_format.alignment = WD_ALIGN_PARAGRAPH.LEFT
            st.paragraph_format.line_spacing = 1.15
        doc.styles["Heading 1"].paragraph_format.page_break_before = True
        doc.styles["Heading 1"].paragraph_format.alignment = WD_ALIGN_PARAGRAPH.CENTER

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

        # Word chỉ nhận style mục lục có sẵn tên viết thường "toc 1"
        for name, indent in (("toc 1", 0), ("toc 2", 0.5), ("toc 3", 1), ("toc 4", 1.5)):
            try:
                st = doc.styles[name]
            except KeyError:
                st = doc.styles.add_style(name, 1, builtin=True)
            style_font(st, size=13, bold=(name == "toc 1"))
            st.paragraph_format.space_after = Pt(1)
            st.paragraph_format.line_spacing = 1.08
            st.paragraph_format.left_indent = Cm(indent)
            st.paragraph_format.alignment = WD_ALIGN_PARAGRAPH.LEFT
            st.paragraph_format.tab_stops.add_tab_stop(Cm(TEXT_WIDTH_CM), WD_TAB_ALIGNMENT.RIGHT, 1)

    def para(self, text="", bold=False, italic=False, size=None, align=None, after=None, style=None, keep_next=False):
        p = self.doc.add_paragraph(style=style)
        if text:
            add_rich(p, text, bold=bold, italic=italic, size=size)
            align_left_if_stretched(p, text)
        if align is not None:
            p.alignment = align
        if after is not None:
            p.paragraph_format.space_after = Pt(after)
        if keep_next:
            p.paragraph_format.keep_with_next = True
        return p

    def bullets(self, items, level=1):
        for it in items:
            p = self.doc.add_paragraph(style="List Bullet" if level == 1 else "List Bullet 2")
            add_rich(p, it)
            align_left_if_stretched(p, it)

    def h1(self, text):
        return self.doc.add_heading(text, level=1)

    def h2(self, text):
        return self.doc.add_heading(text, level=2)

    def h3(self, text):
        return self.doc.add_heading(text, level=3)

    def h4(self, text):
        return self.doc.add_heading(text, level=4)

    def caption(self, kind, text):
        p = self.doc.add_paragraph(style="Caption")
        r = p.add_run(f"{kind} ")
        set_run_font(r, size=11, italic=True, bold=True)
        add_field(p, f"SEQ {SEQ_ID.get(kind, kind)} \\* ARABIC", "1")
        for r in p.runs[-3:]:
            set_run_font(r, size=11, italic=True, bold=True)
        r = p.add_run(f": {text}")
        set_run_font(r, size=11, italic=True)
        return p

    def figure(self, file, text, width_cm=15.5):
        path = os.path.join(self.img_dir, file)
        image = Image.from_file(path)
        # hình dọc (swimlane...) thu theo chiều cao để không tràn trang
        width_cm = min(width_cm, MAX_FIGURE_HEIGHT_CM * image.px_width / image.px_height)
        p = self.doc.add_paragraph()
        p.alignment = WD_ALIGN_PARAGRAPH.CENTER
        p.paragraph_format.keep_with_next = True
        p.paragraph_format.space_after = Pt(2)
        p.add_run().add_picture(path, width=Cm(width_cm))
        self.caption("Hình", text)

    def table(self, headers, rows, widths, cap=None, size=11.5, center_cols=()):
        if cap:
            c = self.caption("Bảng", cap)
            c.paragraph_format.keep_with_next = True
        t = self.doc.add_table(rows=1, cols=len(headers))
        t.style = "Table Grid"
        t.alignment = WD_TABLE_ALIGNMENT.CENTER
        t.autofit = False
        for i, h in enumerate(headers):
            cell = t.rows[0].cells[i]
            cell_text(cell, h, bold=True, size=size, align=WD_ALIGN_PARAGRAPH.CENTER)
            shade(cell, "D9E2F3")
            for p in cell.paragraphs:  # dòng tiêu đề đi cùng dòng dữ liệu đầu tiên
                p.paragraph_format.keep_with_next = True
        # lặp lại dòng tiêu đề khi bảng sang trang
        trpr = t.rows[0]._tr.get_or_add_trPr()
        th = OxmlElement("w:tblHeader")
        th.set(qn("w:val"), "true")
        trpr.append(th)
        for row in rows:
            cells = t.add_row().cells
            for i, v in enumerate(row):
                cell_text(cells[i], v, size=size, align=WD_ALIGN_PARAGRAPH.CENTER if i in center_cols else None)
        for row in t.rows:  # một dòng không bị cắt đôi ở cuối trang (khung mã SQL thì được ngắt)
            row._tr.get_or_add_trPr().append(OxmlElement("w:cantSplit"))
        for i, w in enumerate(widths):
            t.columns[i].width = Cm(w)  # gridCol: Word dùng giá trị này khi autofit tắt
            for row in t.rows:
                row.cells[i].width = Cm(w)
        self.doc.add_paragraph().paragraph_format.space_after = Pt(2)
        return t

    def code(self, src, cap_text=None):
        """Khung mã. Có cap_text thì là mã nguồn được đánh số; không thì in đúng từng ký tự."""
        if cap_text:
            c = self.caption("Mã nguồn", cap_text)
            c.paragraph_format.keep_with_next = True
            c.paragraph_format.space_after = Pt(3)
            src = src.rstrip().replace("\t", "    ")
        t = self.doc.add_table(rows=1, cols=1)
        t.style = "Table Grid"
        t.alignment = WD_TABLE_ALIGNMENT.CENTER
        t.autofit = False
        t.columns[0].width = Cm(TEXT_WIDTH_CM)
        cell = t.rows[0].cells[0]
        cell.width = Cm(TEXT_WIDTH_CM)
        shade(cell, "F4F6F8")
        lines = src.split("\n")
        if not cap_text and len(lines) <= SHORT_CODE_LINES:
            t.rows[0]._tr.get_or_add_trPr().append(OxmlElement("w:cantSplit"))
        for i, line in enumerate(lines):
            p = cell.paragraphs[0] if i == 0 else cell.add_paragraph()
            p.paragraph_format.space_after = Pt(0)
            p.paragraph_format.line_spacing = 1.0
            # dòng dài tự xuống hàng, phần nối thụt vào sau cột số dòng
            p.paragraph_format.left_indent = Pt(22)
            p.paragraph_format.first_line_indent = Pt(-22)
            if "\t" in line:  # mốc tab cách nhau 4 ký tự, tính từ cột mã
                for k in range(1, 9):
                    p.paragraph_format.tab_stops.add_tab_stop(Pt(22 + 17.6 * k))
            p.alignment = WD_ALIGN_PARAGRAPH.LEFT
            num = p.add_run(f"{i + 1:>3}  ")
            set_run_font(num, name=CODE_FONT, size=8, color="8C8C8C")
            r = p.add_run(line)
            set_run_font(r, name=CODE_FONT, size=8)
        self.doc.add_paragraph().paragraph_format.space_after = Pt(2)

    def missing(self, name):
        """Khung đánh dấu hình hoặc file SQL chưa có trong bản nháp."""
        t = self.doc.add_table(rows=1, cols=1)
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
        cell_text(cell, f"[CHƯA CÓ: {name}]", italic=True, size=11, align=WD_ALIGN_PARAGRAPH.CENTER)
        cell.paragraphs[0].runs[0].font.color.rgb = RGBColor.from_string("7F7F7F")
        self.doc.add_paragraph().paragraph_format.space_after = Pt(2)

    def header_footer(self, section, title, right):
        hp = section.header.paragraphs[0]
        hp.text = ""
        # style Header mặc định có tab giữa (4680) và phải (9360 twips): xóa để dùng tab phải đúng lề 16 cm
        for pos in (4680, 9360):
            hp.paragraph_format.tab_stops.add_tab_stop(Twips(pos), WD_TAB_ALIGNMENT.CLEAR)
        hp.paragraph_format.tab_stops.add_tab_stop(Cm(TEXT_WIDTH_CM), WD_TAB_ALIGNMENT.RIGHT)
        r = hp.add_run(f"{title}\t{right}")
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
