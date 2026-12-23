"""Ghép báo cáo BTL Hệ quản trị CSDL từ các file Markdown trong docs/report/hqtcsdl.

    python docs/report/scripts/build_hqtcsdl.py [--de-cuong] [--nop] <thư mục ra>

Sau đó cập nhật mục lục và xuất PDF bằng Word (đường dẫn tuyệt đối):
    powershell -File docs/report/scripts/word_finalize.ps1 <file.docx> <file.pdf>

Cú pháp Markdown được hiểu (mọi cú pháp khác bị báo lỗi kèm tên file và số dòng):
    # / ## / ### / ####   tiêu đề chương, mục, tiểu mục, phần (không dùng ** hay ` trong tiêu đề)
    đoạn văn              các dòng liền nhau là một đoạn; dùng được **đậm** và `mã`
    - gạch đầu dòng       một cấp, mỗi ý một dòng ('-5' đầu dòng là số âm)
    | a | b |             bảng, dòng thứ hai là |---|---|; đoạn **Nhãn:** ngay trên là tên bảng
    ![chú thích](img/ten.png)     đứng riêng một dòng; chú thích không dùng ** hay `
    ![chú thích](img/ten.png){12cm}   chọn độ rộng hình, 5 đến 15.5 (cm); không ghi thì 15.5
    {{sql:tv1/vw_product_list}}   chèn nguyên văn database/sql/tv1/vw_product_list.sql
    ```sql ... ```        câu lệnh gọi đối tượng, in nguyên văn, không đánh số mã nguồn (đến 15 dòng
                          thì không cắt trang)
                          (mã tạo đối tượng phải dùng {{sql:...}}, không chép vào đây)
"""
import argparse
import codecs
import json
import re
import sys
from pathlib import Path

from docx.enum.table import WD_TABLE_ALIGNMENT
from docx.enum.text import WD_ALIGN_PARAGRAPH
from docx.image.exceptions import UnrecognizedImageError
from docx.shared import Cm

from docx_kit import (CELL_PADDING_CM, INLINE, TEXT_WIDTH_CM, Kit, add_field, cell_text, set_run_font,
                      keep_hyphens, word_width_cm)

ROOT = Path(__file__).resolve().parents[3]
COURSE = "Hệ quản trị CSDL"
TOPIC = "Xây dựng ứng dụng quản lý kho hàng trên SQL Server"
LECTURER = "Lê Thị Tú Kiên"
FACULTY = "KHOA CNTT - TLU"

# bảng "Cấu trúc file báo cáo" của kế hoạch: thiếu file nào thì bản nháp đánh dấu, --nop dừng
CONTENT_FILES = tuple(
    [f"noi-dung/ch1/{n}.md" for n in ("1-1", "1-2-1-1", "1-2-1-2", "1-2-1-3", "1-2-1-4")]
    + ["noi-dung/ch2/2-1.md", "noi-dung/ch2/2-2.md"]
    + [f"noi-dung/ch3/3-{m}/{n}.md" for m in range(1, 7) for n in ("0-mo-dau", "tv1", "tv2", "tv3", "tv4", "tv5")])

IMAGE_HELP = ("viết ![chú thích](img/ten.png) đứng riêng một dòng; tên file không có dấu cách, ( ) \\ :, "
              "chú thích không có ]; sau ) chỉ được thêm độ rộng như {12cm} (số từ 5 đến 15.5, dấu chấm)")
SQL_HELP = ("viết {{sql:tv1/tên}} đứng riêng một dòng: không có đuôi .sql, không có database/sql/, "
            "dùng dấu /")
IMAGE = re.compile(r"!\[([^\]]*)\]\((img/[^()\\:\s]+)\)(?:\{(\d+(?:\.\d+)?)cm\})?")
SQL = re.compile(r"\{\{sql:([\w-]+/[\w-]+)\}\}")
LABEL = re.compile(r"\*\*[^*]+\*\*[.:]?")  # đoạn chỉ gồm nhãn in đậm
CREATE_OBJECT = re.compile(
    r"\bCREATE\s+OR\s+ALTER\s+(?:VIEW|PROCEDURE|PROC|FUNCTION|TRIGGER)\s+([\w.\[\]\"]+)", re.IGNORECASE)
SEPARATOR = re.compile(r"\|(\s*:?-+:?\s*\|)+")
# chỉ tên thẻ thật, thuộc tính phải có =giá_trị: "a<b và c>d" là chữ thường
HTML_TAG = (r"(?i)</?(a|b|i|u|s|p|br|hr|em|strong|span|div|img|font|center|code|pre|sub|sup|small|mark|kbd|"
            r"table|thead|tbody|tr|td|th|ul|ol|li|h[1-6]|details|summary|blockquote)"
            r"(\s+[\w-]+\s*=\s*(\"[^\"]*\"|'[^']*'|[^\s<>\"']+))*\s*/?>")
UNSUPPORTED_LINE = (
    (r"\s", "thụt đầu dòng (gạch đầu dòng lồng nhau, khối mã) không được hỗ trợ"),
    (r"~~~", "khối ~~~ không được hỗ trợ; dùng ```sql"),
    (r">", "trích dẫn > không được hỗ trợ"),
    (r"(-{3,}|\*{3,}|_{3,}|={3,})\s*$", "đường kẻ ngang không được hỗ trợ"),
    (r"(?=[^-]*-)(?=[^|:]*[|:])[|:\- ]+$", "bảng phải bắt đầu và kết thúc mỗi dòng bằng |"),
    (r"-(?![ \d])", "gạch đầu dòng phải có dấu cách sau '-' và có nội dung"),  # '-5' là số âm
    (r"•|–(?=[^\s\d])", "gạch đầu dòng phải viết bằng '- ', không dùng • hay –"),
    (r"([*+]|\d+[.)])\s", "chỉ hỗ trợ gạch đầu dòng bằng '- '"),
)


class BuildError(Exception):
    pass


# ------------------------------------------------------------------ đọc Markdown
def inline_error(text):
    """Lý do chuỗi chứa cú pháp không hỗ trợ, hoặc None."""
    if any(m.startswith("**") and "`" in m for m in re.findall(INLINE, text)):
        return "không lồng `mã` trong **đậm**"
    rest = re.sub(INLINE, " ", text)
    for pattern, reason in (
            (r"`", "dấu ` không khép"),
            (r"\*", "chỉ hỗ trợ **đậm**; nếu cần dấu * thì đặt trong `...`"),
            (r"(?<!\w)__\w.*?__(?!\w)|~~", "chỉ hỗ trợ **đậm** và `mã`"),
            (r"!\[", IMAGE_HELP),
            (r"\[[^\]]*\]\([^)]*\)", "liên kết không được hỗ trợ"),
            (r"\{\{|\}\}", SQL_HELP),
            (r"(?<!\{)\{sql:", SQL_HELP),
            (r"<!(--|—|–)", "chú thích <!-- --> không được hỗ trợ (sẽ bị in vào báo cáo)"),  # Word hay đổi -- thành —
            (HTML_TAG, "thẻ HTML không được hỗ trợ (đặt trong `...`)")):
        if re.search(pattern, rest):
            return reason
    return None


def cells_of(line):
    """Tách dòng bảng theo |, trừ dấu | nằm trong `mã`."""
    pieces = line[1:-1].split("|")
    cells = []
    for piece in pieces:
        if cells and cells[-1].count("`") % 2:  # đang ở giữa `mã`
            cells[-1] += "|" + piece
        else:
            cells.append(piece)
    if cells and cells[-1].count("`") % 2:  # ` không khép: tách thường để báo đúng lỗi
        cells = pieces
    return [c.strip() for c in cells]


def parse_fence(lines, start, objects):
    """Đọc khối mở ở lines[start]. Trả về (dòng kế tiếp, mã, số dòng lỗi, lỗi)."""
    end = next((j for j in range(start + 1, len(lines)) if lines[j].rstrip() == "```"), None)
    if end is None:
        return len(lines), None, start + 1, "khối ``` chưa được đóng bằng một dòng ```"
    code = "\n".join(lines[start + 1:end])
    error_line, reason = start + 1, None
    # chỉ chặn khi đúng là một đối tượng của dự án; cú pháp tổng quát với tên giả thì được
    create = next((m for m in CREATE_OBJECT.finditer(code)
                   if re.sub(r'[\[\]"]', "", m[1]).split(".")[-1].lower() in objects), None)
    if lines[start].rstrip() != "```sql":
        reason = "khối mã phải mở bằng đúng ```sql"
    elif not code.strip():
        reason = "khối ```sql đang trống"
    elif create:
        error_line += code[:create.start()].count("\n") + 1
        found = objects[re.sub(r'[\[\]"]', "", create[1]).split(".")[-1].lower()]
        reason = f"mã tạo đối tượng phải lấy từ database/sql: viết {{{{sql:{found}}}}} thay vì chép vào ```sql"
    return end + 1, code, error_line, reason


def parse(text, name, objects):
    """Trả về (các khối, các lỗi). Mỗi khối là (loại, số dòng, dữ liệu...)."""
    lines = text.split("\n")
    blocks, errors = [], []
    open_block = None  # đoạn văn đang nối dòng

    def fail(number, reason):
        errors.append(f"{name}:{number}: {reason}")

    def check(number, value):
        reason = inline_error(value)
        if reason:
            fail(number, reason)

    i = 0
    while i < len(lines):
        line, number = lines[i].rstrip(), i + 1
        i += 1
        continued, open_block = open_block, None
        if not line:
            continue
        if line.startswith("```"):
            i, code, error_line, reason = parse_fence(lines, i - 1, objects)
            if reason:
                fail(error_line, reason)
            else:
                blocks.append(("fence", number, code))
            continue
        if "\t" in lines[i - 1]:
            fail(number, "dòng chứa ký tự tab; dùng dấu cách")
            continue
        unsupported = next((why for pattern, why in UNSUPPORTED_LINE if re.match(pattern, line)), None)
        if unsupported:
            fail(number, unsupported)
        elif line.startswith("#"):
            m = re.fullmatch(r"(#{1,4}) +([^#\s].*)", line)
            if not m:
                fail(number, "tiêu đề phải là '# ' đến '#### ' kèm nội dung")
            elif re.search(r"`|\*\*", m[2]):
                fail(number, "tiêu đề không dùng ** hay `")
            else:
                check(number, m[2])
                blocks.append(("h", number, len(m[1]), m[2]))
        elif line.startswith("- "):
            item = line[2:].strip()
            check(number, item)
            blocks.append(("ul", number, item))
        elif line.startswith("|"):
            rows = [(number, line)]
            while i < len(lines) and lines[i].startswith("|"):
                rows.append((i + 1, lines[i].rstrip()))
                i += 1
            if len(rows) < 2 or not SEPARATOR.fullmatch(rows[1][1]):
                fail(number, "bảng cần dòng tiêu đề rồi dòng |---|---|")
                continue
            for row_number, _ in rows[1:]:  # dòng đầu đã được kiểm ở trên
                if "\t" in lines[row_number - 1]:
                    fail(row_number, "dòng chứa ký tự tab; dùng dấu cách")
            table = []
            width = len(cells_of(rows[0][1]))
            for row_number, row in [rows[0], *rows[2:]]:
                cells = cells_of(row)
                if not row.endswith("|") or len(cells) != width:
                    fail(row_number, f"dòng bảng phải có đúng {width} ô và kết thúc bằng |")
                    continue
                for cell in cells:
                    check(row_number, cell)
                table.append(cells)
            if len(cells_of(rows[1][1])) != width:
                fail(rows[1][0], f"dòng kẻ phải có đúng {width} ô")
            blocks.append(("table", number, table))
        elif (m := IMAGE.fullmatch(line)) and 5 <= float(m[3] or 15.5) <= 15.5:
            if ".." in m[2].split("/"):
                fail(number, "đường dẫn hình phải nằm trong img/")
            if re.search(r"`|\*\*", m[1]):
                fail(number, "chú thích hình không dùng ** hay `")
            else:
                check(number, m[1])
            blocks.append(("img", number, m[1], m[2], float(m[3] or 15.5)))
        elif m := SQL.fullmatch(line):
            blocks.append(("sql", number, m[1]))
        elif line.startswith("!["):
            fail(number, IMAGE_HELP)
        elif line.startswith("{{"):
            fail(number, SQL_HELP)
        else:
            check(number, line)
            if continued:
                continued[2] += " " + line
                open_block = continued
            else:
                open_block = ["p", number, line]
                blocks.append(open_block)
    return blocks, errors


def read_text(path, name):
    data = path.read_bytes()
    utf16 = data.startswith((codecs.BOM_UTF16_LE, codecs.BOM_UTF16_BE))  # SSMS hay lưu UTF-16
    try:
        text = data.decode("utf-16" if utf16 else "utf-8-sig")
    except UnicodeDecodeError:
        raise BuildError(f"{name}: không đọc được, hãy lưu file bằng UTF-8")
    return text.replace("\r\n", "\n")


# ------------------------------------------------------------------ thông tin nhóm
def read_group(path):
    """Trả về (thông tin nhóm, danh sách mục còn thiếu)."""
    if not path.is_file():
        raise BuildError(f"Không thấy {path.name}")
    try:
        data = json.loads(read_text(path, path.name))
        group = {k: str(data.get(k) or "").strip() for k in ("ma_nhom", "ma_lop")}
        group["thanh_vien"] = [{k: str(m.get(k) or "").strip() for k in ("ma_sv", "ho_ten", "phan_viec")}
                               for m in data.get("thanh_vien", [])]
    except (json.JSONDecodeError, AttributeError, TypeError) as e:
        raise BuildError(f"{path.name} sai định dạng: {e}")

    for key in ("ma_nhom", "ma_lop"):
        if re.search(r'[\\/:*?"<>|]', group[key]):
            raise BuildError(f"{path.name}: {key} chứa ký tự không dùng được trong tên file")
    missing = [f"{path.name}: {k}" for k in ("ma_nhom", "ma_lop") if not group[k]]
    if len(group["thanh_vien"]) != 5:
        missing.append(f"{path.name}: thanh_vien phải có đúng 5 thành viên")
    for i, member in enumerate(group["thanh_vien"], 1):
        missing += [f"{path.name}: thanh_vien[{i}].{k}" for k, v in member.items() if not v]
    return group, missing


# ------------------------------------------------------------------ dựng tài liệu
def cover(kit, group, title):
    def line(text, size=13, bold=False, after=4, italic=False):
        p = kit.para(align=WD_ALIGN_PARAGRAPH.CENTER, after=after)
        set_run_font(p.add_run(text), size=size, bold=bold, italic=italic)
        p.paragraph_format.line_spacing = 1.15

    line(FACULTY, 14, True, 48)
    line(title, 20, True, 8)
    line(f"Môn học: {COURSE}", 14, after=36)
    line("Đề tài:", after=4)
    line(TOPIC.upper(), 18, True, 36)

    info = kit.doc.add_table(rows=3, cols=2)
    info.alignment = WD_TABLE_ALIGNMENT.CENTER
    for row, (key, value) in zip(info.rows, (("Giảng viên:", LECTURER), ("Mã lớp:", group["ma_lop"]),
                                             ("Mã nhóm:", group["ma_nhom"]))):
        cell_text(row.cells[0], key, bold=True, size=13)
        cell_text(row.cells[1], value, size=13)
        row.cells[0].width, row.cells[1].width = Cm(4), Cm(7)
    kit.para(after=12)
    line("Các thành viên trong nhóm:", bold=True, after=6)
    rows = [[str(i), m["ma_sv"], m["ho_ten"], m["phan_viec"]] for i, m in enumerate(group["thanh_vien"], 1)]
    kit.table(["STT", "Mã SV", "Họ và tên", "Phần việc"], rows, (1.2, 2.6, 4.2, 8), center_cols=(0,))


def column_widths(rows):
    """Chia 16 cm theo độ dài nội dung, nhưng cột nào cũng đủ chỗ cho từ dài nhất của nó (nếu được)."""
    columns = range(len(rows[0]))
    weights = [min(max(max(len(row[i]) for row in rows), 6), 40) for i in columns]

    def needed(soft):
        return [max(word_width_cm(row[i], bold=r == 0, soft=soft) for r, row in enumerate(rows)) + CELL_PADDING_CM
                for i in columns]

    need, soft = needed(soft=False), needed(soft=True)
    # không đủ chỗ: lần lượt cho từ dài nhất phải xuống dòng, từ ngắn ở cột khác vẫn nguyên
    for i in sorted(columns, key=lambda i: need[i], reverse=True):
        if sum(need) <= TEXT_WIDTH_CM:
            break
        # cột này vẫn phải đủ chỗ cho mọi từ còn có thể vừa khi các cột khác ở mức tối thiểu
        room = TEXT_WIDTH_CM - sum(need) + need[i]
        whole = (word_width_cm(row[i], bold=r == 0) + CELL_PADDING_CM for r, row in enumerate(rows))
        need[i] = max([soft[i], *(w for w in whole if w <= room)])
    if sum(need) > TEXT_WIDTH_CM:  # quá nhiều cột: bóp các cột rộng nhất xuống bằng nhau
        lo, hi = 0.0, TEXT_WIDTH_CM
        for _ in range(50):
            cap = (lo + hi) / 2
            lo, hi = (cap, hi) if sum(min(n, cap) for n in need) <= TEXT_WIDTH_CM else (lo, cap)
        return [min(n, lo) for n in need]
    fixed = set()
    while True:  # cột thiếu chỗ được đúng mức tối thiểu, phần còn lại chia cho các cột khác
        rest = TEXT_WIDTH_CM - sum(need[i] for i in fixed)
        total = sum(weights[i] for i in columns if i not in fixed)
        widths = [need[i] if i in fixed else rest * weights[i] / total for i in columns]
        short = {i for i in columns if widths[i] < need[i]}
        if not short:
            return widths
        fixed |= short


def fit_table(rows, number, name, warnings):
    """Độ rộng cột; ô có từ rộng hơn cột thì cho ngắt sau '_', '.', '/', kèm cảnh báo.
    Trả về (các dòng, độ rộng, các ô (dòng, cột) có từ vừa cột)."""
    widths = column_widths(rows)
    rows = [list(row) for row in rows]
    fitting = []
    for r, row in enumerate(rows):
        line = number if r == 0 else number + 1 + r
        for i, cell in enumerate(row):
            if word_width_cm(cell, bold=r == 0) + CELL_PADDING_CM <= widths[i] + 0.001:
                fitting.append((r, i))
                continue
            row[i] = re.sub(r"([_./])(?=\w)", "\\1\u200b", cell)  # U+200B: chỗ được phép xuống dòng
            fits = word_width_cm(cell, bold=r == 0, soft=True) + CELL_PADDING_CM <= widths[i] + 0.001
            how = "cho xuống dòng ở - _ . /" if fits else "Word sẽ cắt giữa từ"
            warnings.append(f"{name}:{line}: cột {i + 1} không đủ rộng cho “{cell}”: {how}")
    return rows, widths, fitting


def render(kit, blocks, root, name, missing, warnings, members):
    """members: thay ô bảng chỉ ghi "TV1" bằng họ tên, "tên TV1" bằng tên gọi."""
    for index, block in enumerate(blocks):
        kind, number = block[0], block[1]
        try:
            if kind == "h":
                (kit.h1, kit.h2, kit.h3, kit.h4)[block[2] - 1](block[3])
            elif kind == "p":
                # đoạn mở đầu bằng nhãn in đậm ngay trước bảng là tên bảng: không để rớt lại trang trước
                after = blocks[index + 1][0] if index + 1 < len(blocks) else None
                title = block[2].startswith("**") and after == "table"
                # câu dẫn kết thúc bằng dấu hai chấm đi cùng bảng hoặc khối mã nó giới thiệu
                title = title or (block[2].endswith(":") and after in ("table", "fence"))
                # đoạn chỉ có nhãn (Mục đích, Mã lệnh...) đi cùng khối ngay sau nó
                kit.para(block[2], keep_next=title or bool(LABEL.fullmatch(block[2])))
            elif kind == "ul":
                kit.bullets([block[2]])
            elif kind == "fence":
                kit.code(block[2])
            elif kind == "table":
                (header, *rows), widths, fitting = fit_table(
                    [[members.get(cell, cell) for cell in row] for row in block[2]], number, name, warnings)
                table = kit.table(header, rows, widths)
                for r, i in fitting:
                    keep_hyphens(table.rows[r].cells[i])
            elif kind == "img":
                caption, rel = block[2], block[3]
                if (Path(kit.img_dir).parent / rel).is_file():
                    kit.figure(rel.removeprefix("img/"), caption, block[4])
                else:
                    missing.append(rel)
                    kit.missing(rel)
            else:
                rel = f"database/sql/{block[2]}.sql"
                path = root / rel
                source = read_text(path, rel) if path.is_file() else ""
                if source.strip():
                    kit.code(source, rel)
                else:
                    missing.append(rel)
                    kit.missing(rel)
        except UnrecognizedImageError:
            raise BuildError(f"{name}:{number}: file hình hỏng hoặc không phải ảnh: {block[3]}")
        except ValueError as e:  # ký tự điều khiển mà Word không nhận
            raise BuildError(f"{name}:{number}: {e}")


def build(root, out_dir, de_cuong=False, nop=False):
    """Ghép báo cáo (hoặc đề cương), trả về (đường dẫn docx, các mục còn thiếu, các cảnh báo)."""
    src = root / "docs" / "report" / "hqtcsdl"
    group, missing = read_group(src / "thong-tin-nhom.json")

    if de_cuong:
        expected, found = [], {"de-cuong.md"} if (src / "de-cuong.md").is_file() else set()
    else:
        expected = CONTENT_FILES
        found = {p.relative_to(src).as_posix() for p in (src / "noi-dung").rglob("*.md") if p.is_file()}
    if not found:
        raise BuildError(f"Không có file nội dung trong {src}")

    objects = {p.stem.lower(): f"{p.parent.name}/{p.stem}" for p in (root / "database" / "sql").rglob("*.sql")}
    parsed, errors, warnings = [], [], []
    for name in sorted(found.union(expected), key=lambda n: n.split("/")):
        if name not in found:
            parsed.append((name, None))  # file bị xóa hoặc đổi tên
            continue
        blocks, file_errors = parse(read_text(src / name, name), name, objects)
        parsed.append((name, blocks))
        errors += file_errors
    if errors:
        raise BuildError("Markdown không hỗ trợ:\n  " + "\n  ".join(errors))

    title = "ĐỀ CƯƠNG BÀI TẬP LỚN" if de_cuong else "BÁO CÁO BÀI TẬP LỚN"
    kit = Kit(src / "img")
    kit.setup_styles()
    section = kit.doc.sections[0]
    section.page_height, section.page_width = Cm(29.7), Cm(21)
    section.left_margin, section.right_margin = Cm(3), Cm(2)
    section.top_margin, section.bottom_margin = Cm(2), Cm(2)
    section.different_first_page_header_footer = True
    codes = group["ma_nhom"] and group["ma_lop"]
    kit.header_footer(section, f"BTL {COURSE} – Quản lý kho hàng",
                      f"Nhóm {group['ma_nhom']}" if codes else "BẢN NHÁP")
    cover(kit, group, title)
    members = {f"TV{i}": m["ho_ten"] for i, m in enumerate(group["thanh_vien"], 1) if m["ho_ten"]}
    members.update({f"tên {k}": v.split()[-1] for k, v in list(members.items())})  # cột hẹp chỉ ghi tên

    heading = kit.para(align=WD_ALIGN_PARAGRAPH.CENTER)
    heading.paragraph_format.page_break_before = True
    set_run_font(heading.add_run("MỤC LỤC"), size=16, bold=True)
    add_field(kit.para(), 'TOC \\o "1-4" \\h \\z \\u', "[Nhấn chuột phải → Update Field để cập nhật mục lục]")

    first = next((blocks for _, blocks in parsed if blocks != []), [])
    if first is None or (first and (first[0][0], first[0][2]) != ("h", 1)):  # Heading 1 đã tự sang trang
        kit.doc.add_page_break()
    for name, blocks in parsed:
        if blocks is None:
            missing.append(name)
            kit.missing(name)
        else:
            render(kit, blocks, root, name, missing, warnings, members)

    missing = list(dict.fromkeys(missing))
    if nop and missing:
        raise BuildError("Chưa nộp được, còn thiếu:\n  " + "\n  ".join(missing))

    kind = "DeCuong" if de_cuong else "BaoCao"
    out = out_dir / (f"{group['ma_nhom']}_{group['ma_lop']}_{kind}.docx" if codes else f"BANNHAP_{kind}.docx")
    out_dir.mkdir(parents=True, exist_ok=True)
    try:
        kit.doc.save(str(out))
    except PermissionError:
        raise BuildError(f"Không ghi được {out}: hãy đóng file này trong Word rồi chạy lại")
    return out, missing, warnings


def main(argv=None, root=ROOT):
    for stream in (sys.stdout, sys.stderr):
        if hasattr(stream, "reconfigure"):
            stream.reconfigure(encoding="utf-8")  # console Windows mặc định không in được tiếng Việt
    parser = argparse.ArgumentParser(description="Ghép báo cáo BTL HQTCSDL từ Markdown.")
    parser.add_argument("--de-cuong", action="store_true", help="ghép đề cương từ de-cuong.md")
    parser.add_argument("--nop", action="store_true", help="bản nộp: dừng nếu còn thiếu bất cứ thứ gì")
    parser.add_argument("thu_muc_ra", type=Path)
    args = parser.parse_args(argv)
    try:
        out, missing, warnings = build(root, args.thu_muc_ra, args.de_cuong, args.nop)
    except BuildError as e:
        print(e, file=sys.stderr)
        return 1
    for item in missing:
        print(f"Còn thiếu: {item}")
    for item in warnings:
        print(f"Cảnh báo: {item}")
    print(f"Đã ghép: {out}")
    return 0


if __name__ == "__main__":
    sys.exit(main())
