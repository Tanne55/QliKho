import contextlib
import io
import json
import re
import shutil
import tempfile
import unittest
from pathlib import Path

from docx import Document
from docx.enum.text import WD_ALIGN_PARAGRAPH
from docx.oxml.ns import qn

import build_hqtcsdl

REAL_ROOT = Path(__file__).resolve().parents[3]
# PNG 1x1 hợp lệ
PNG = bytes.fromhex(
    "89504e470d0a1a0a0000000d49484452000000010000000108060000001f15c489"
    "0000000d49444154789c63f8cfc0f01f00050001ff89993d1d0000000049454e44ae426082")


# bảng "Cấu trúc file báo cáo" của kế hoạch
EXPECTED_FILES = (
    [f"ch1/{n}.md" for n in ("1-1", "1-2-1-1", "1-2-1-2", "1-2-1-3", "1-2-1-4")]
    + ["ch2/2-1.md", "ch2/2-2.md"]
    + [f"ch3/3-{m}/{n}.md" for m in range(1, 7) for n in ("0-mo-dau", "tv1", "tv2", "tv3", "tv4", "tv5")])


class BuildCase(unittest.TestCase):
    def setUp(self):
        tmp = tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        self.root = Path(tmp.name)
        self.src = self.root / "docs" / "report" / "hqtcsdl"
        self.out = self.root / "out"
        self.info(ma_nhom="N01", ma_lop="K66A")
        for rel in EXPECTED_FILES:
            self.md("", rel=rel)

    def write(self, rel, text, encoding="utf-8"):
        path = self.root / rel
        path.parent.mkdir(parents=True, exist_ok=True)
        path.write_text(text, encoding=encoding)
        return path

    def md(self, text, rel="ch1/1-1.md"):
        return self.write(f"docs/report/hqtcsdl/noi-dung/{rel}", text)

    def info(self, **kw):
        data = {"ma_nhom": "", "ma_lop": "",
                "thanh_vien": [{"ma_sv": f"SV{i}", "ho_ten": f"Người {i}", "phan_viec": "Việc"}
                               for i in range(1, 6)]}
        data.update(kw)
        self.write("docs/report/hqtcsdl/thong-tin-nhom.json", json.dumps(data, ensure_ascii=False))

    def run_build(self, *flags):
        out, err = io.StringIO(), io.StringIO()
        with contextlib.redirect_stdout(out), contextlib.redirect_stderr(err):
            code = build_hqtcsdl.main([*flags, str(self.out)], root=self.root)
        return code, out.getvalue() + err.getvalue()

    def build(self, *flags, name="N01_K66A_BaoCao.docx"):
        code, log = self.run_build(*flags)
        self.assertEqual(code, 0, log)
        return Document(str(self.out / name))

    @staticmethod
    def code_blocks(doc):
        """Nội dung các khung mã (bỏ số dòng)."""
        return ["\n".join(p.runs[-1].text for p in t.rows[0].cells[0].paragraphs)
                for t in doc.tables if len(t.columns) == 1]

    @staticmethod
    def all_text(doc):
        parts = [p.text for p in doc.paragraphs]
        parts += [c.text for t in doc.tables for r in t.rows for c in r.cells]
        return "\n".join(parts)


class BriefTests(BuildCase):
    def test_sql_include_is_verbatim(self):
        sql = "CREATE TRIGGER t ON p AS\n    THROW 50001, N'Tồn kho không được âm', 1;"
        path = self.write("database/sql/tv1/trg_x.sql", sql + "\n")
        self.md("{{sql:tv1/trg_x}}\n")
        self.assertEqual(self.code_blocks(self.build()), [sql])

        path.write_text("SELECT N'Đã đổi' AS x;\n", encoding="utf-8")
        self.assertEqual(self.code_blocks(self.build()), ["SELECT N'Đã đổi' AS x;"])

    def test_headings_follow_spec(self):
        shutil.rmtree(self.src / "noi-dung")
        shutil.copytree(REAL_ROOT / "docs/report/hqtcsdl/noi-dung", self.src / "noi-dung")
        doc = self.build()
        heads = [(p.style.name, p.text) for p in doc.paragraphs if p.style.name.startswith("Heading")]
        # người viết được thêm tiêu đề con; chỉ chốt chương, mục của đề và hai phần của 1.2.1.4
        fixed = re.compile(r"(1\.1|1\.2|1\.2\.1\.\d|2\.\d|3\.\d)\. |(Biểu đồ CSDL quan hệ|Mô tả thuộc tính CSDL)$")
        self.assertEqual([(int(s[-1]), t) for s, t in heads if s == "Heading 1" or fixed.match(t)], [
            (1, "CHƯƠNG 1. TÓM TẮT PHÂN TÍCH VÀ THIẾT KẾ HỆ THỐNG"),
            (2, "1.1. Mô tả chung bài toán quản lý"),
            (2, "1.2. Phân tích và thiết kế hệ thống"),
            (3, "1.2.1.1. Biểu đồ swimlane/biểu đồ hoạt động mô tả các luồng nghiệp vụ chính"),
            (3, "1.2.1.2. Biểu đồ ca sử dụng mô tả chức năng hệ thống"),
            (3, "1.2.1.3. Biểu đồ luồng giao diện"),
            (3, "1.2.1.4. Thiết kế CSDL quan hệ"),
            (4, "Biểu đồ CSDL quan hệ"),
            (4, "Mô tả thuộc tính CSDL"),
            (1, "CHƯƠNG 2. THIẾT KẾ PHÂN QUYỀN ỨNG DỤNG"),
            (2, "2.1. Tổng quan về các mô hình phân quyền"),
            (2, "2.2. Thiết kế phân quyền cho hệ thống"),
            (1, "CHƯƠNG 3. THIẾT KẾ CÁC ĐỐI TƯỢNG DỮ LIỆU ỨNG DỤNG"),
            (2, "3.1. Xây dựng view"),
            (2, "3.2. Xây dựng procedure"),
            (2, "3.3. Xây dựng function"),
            (2, "3.4. Xây dựng trigger"),
            (2, "3.5. Xây dựng giao tác"),
            (2, "3.6. Ứng dụng đối tượng dữ liệu")])

    def test_nop_fails_on_missing(self):
        self.info(ma_nhom="", ma_lop="K66A")
        self.md("![Hình A](img/a.png)\n\n{{sql:tv1/khong_co}}\n")
        code, log = self.run_build("--nop")
        self.assertEqual(code, 1)
        for missing in ("img/a.png", "ma_nhom", "database/sql/tv1/khong_co.sql"):
            self.assertIn(missing, log)
        self.assertEqual(list(self.out.glob("*.docx")), [])

    def test_output_name(self):
        self.md("# Một\n")
        self.build()
        self.assertEqual([p.name for p in self.out.glob("*.docx")], ["N01_K66A_BaoCao.docx"])


class OtherTests(BuildCase):
    def test_de_cuong_name_and_content(self):
        self.md("# Không thuộc đề cương\n")
        self.write("docs/report/hqtcsdl/de-cuong.md", "# Đề cương\n")
        doc = self.build("--de-cuong", name="N01_K66A_DeCuong.docx")
        self.assertIn("Đề cương", self.all_text(doc))
        self.assertNotIn("Không thuộc đề cương", self.all_text(doc))

    def test_draft_name_when_codes_empty(self):
        self.info(ma_nhom="", ma_lop="")
        self.md("# Một\n")
        self.build(name="BANNHAP_BaoCao.docx")

    def test_nop_lists_missing_member_fields(self):
        self.info(ma_nhom="N01", ma_lop="K66A",
                  thanh_vien=[{"ma_sv": "", "ho_ten": "", "phan_viec": "x"}])
        self.md("# Một\n")
        code, log = self.run_build("--nop")
        self.assertEqual(code, 1)
        for missing in ("5 thành viên", "thanh_vien[1].ma_sv", "thanh_vien[1].ho_ten"):
            self.assertIn(missing, log)

    def test_nop_succeeds_when_complete(self):
        self.md("![Hình A](img/a.png)\n")
        (self.src / "img").mkdir()
        (self.src / "img" / "a.png").write_bytes(PNG)
        doc = self.build("--nop")
        self.assertEqual(len(doc.inline_shapes), 1)

    def test_draft_frames_for_missing_files(self):
        self.write("database/sql/tv1/rong.sql", "\n")
        self.md("![A](img/a.png)\n\n{{sql:tv1/khong_co}}\n\n{{sql:tv1/rong}}\n")
        text = self.all_text(self.build())
        for name in ("img/a.png", "database/sql/tv1/khong_co.sql", "database/sql/tv1/rong.sql"):
            self.assertIn(f"[CHƯA CÓ: {name}]", text)

    def test_sql_with_bom_and_utf16(self):
        self.write("database/sql/tv1/a.sql", "SELECT N'ấ';\n", encoding="utf-8-sig")
        self.write("database/sql/tv1/b.sql", "SELECT N'ơ';\n", encoding="utf-16")
        self.md("{{sql:tv1/a}}\n{{sql:tv1/b}}\n")
        self.assertEqual(self.code_blocks(self.build()), ["SELECT N'ấ';", "SELECT N'ơ';"])

    def test_markdown_formatting(self):
        self.md("\ufeff## Mục\r\n\r\nDòng một **đậm** và `SELECT *`\r\ndòng hai.\r\n\r\n"
                "- gạch `a_b`\r\n\r\n| Cột | Kiểu |\r\n|---|:--:|\r\n| id | `INT` |\r\n")
        doc = self.build()
        p = next(p for p in doc.paragraphs if p.text.startswith("Dòng một"))
        self.assertEqual(p.text, "Dòng một đậm và SELECT * dòng hai.")
        self.assertTrue(next(r for r in p.runs if r.text == "đậm").bold)
        self.assertEqual(next(r for r in p.runs if r.text == "SELECT *").font.name, "Consolas")
        self.assertIn(("List Bullet", "gạch a_b"), [(p.style.name, p.text) for p in doc.paragraphs])
        table = doc.tables[-1]
        self.assertEqual([[c.text for c in r.cells] for r in table.rows], [["Cột", "Kiểu"], ["id", "INT"]])

    def test_unknown_syntax_reports_file_and_line(self):
        bad = ["##### Năm", "#Liền", "1. số", "* sao", "  - lồng", "> trích", "```sql", "---",
               "<br>", "[liên kết](http://x)", "chữ *nghiêng*", "hở **đậm", "hở `mã",
               "~~gạch~~", "__đậm__", "xem ![a](img/a.png)", "{{sql: tv1/x}}", "{{sql:../x}}",
               "![a](../a.png)", "## Tiêu đề `mã`", "| không có dòng kẻ |",
               "![Sơ đồ (v2) [1]](img/a.png)", "xem ![Sơ đồ [1]](img/a.png)", "<!-- TODO: viết sau -->",
               "chữ <!-- ghi chú", "-ý không cách", "-", "---|---|---", ":--|--:", "--- | ---",
               "![chú `mã`](img/a.png)", "![chú **đậm**](img/a.png)",
               "•ý", "• ý", "–ý", "có\ttab", "- ý\tnữa", "{sql:tv1/x}", "xem {sql:tv1/x}", "<!— ghi chú —>",
               "chữ <!– ghi chú", "chữ<br/>nữa", '<span style="x">chữ</span>']
        for line in bad:
            with self.subTest(line=line):
                self.md(f"# Một\n\n{line}\n", rel="ch2/2-1.md")
                code, log = self.run_build()
                self.assertEqual(code, 1, log)
                self.assertIn("2-1.md:3", log)

    def test_sql_fence_is_verbatim_without_caption(self):
        sql = ("\n-- gọi **thử** `x` | {{sql:tv1/x}} <br>\nEXEC dbo.sp_x\n\t@id = 1,  \n\n"
               "    @ten = N'Đỗ';\n")
        self.md(f"Đoạn trước\n```sql\n{sql}\n```\nĐoạn sau\n")
        doc = self.build()
        self.assertEqual(self.code_blocks(doc), [sql])
        self.assertNotIn("Mã nguồn", self.all_text(doc))
        self.assertEqual([p.text for p in doc.paragraphs if p.text.startswith("Đoạn")], ["Đoạn trước", "Đoạn sau"])

    def test_sql_fence_errors(self):
        cases = {  # nội dung đặt từ dòng 3 -> (dòng báo lỗi, gợi ý)
            "```sql\nSELECT 1;": (3, "```"),
            "```php\n$a = 1;\n```": (3, "```sql"),
            "```\nSELECT 1;\n```": (3, "```sql"),
            "```SQL\nSELECT 1;\n```": (3, "```sql"),
            "```sql\n\n  \n```": (3, "trống"),
            "```sql\nSELECT 1;\ncreate  or\talter VIEW [dbo].[vw_that] AS SELECT 1 a;\n```": (5, "{{sql:tv1/vw_that}}"),
            "```sql\nCREATE OR ALTER PROC\n  dbo.VW_THAT AS SELECT 1;\n```": (4, "{{sql:tv1/vw_that}}"),
        }
        self.write("database/sql/tv1/vw_that.sql", "CREATE OR ALTER VIEW dbo.vw_that AS SELECT 1 a;\n")
        for text, (line, hint) in cases.items():
            with self.subTest(text=text):
                self.md(f"# Một\n\n{text}\n", rel="ch2/2-1.md")
                code, log = self.run_build()
                self.assertEqual(code, 1, log)
                self.assertIn(f"2-1.md:{line}:", log)
                self.assertIn(hint, log)
                self.assertEqual(log.count("2-1.md:"), 1, log)  # không kéo theo lỗi dây chuyền

    def test_table_stays_with_its_title_and_header_repeats(self):
        self.md("Câu dẫn thường.\n\n| c |\n|---|\n| 1 |\n\n**Bảng Roles:** vai trò.\n\n| a |\n|---|\n| 2 |\n")
        doc = self.build()
        keep = {p.text: p.paragraph_format.keep_with_next for p in doc.paragraphs}
        self.assertIs(keep["Bảng Roles: vai trò."], True)
        self.assertIsNone(keep["Câu dẫn thường."])
        for table in doc.tables[-2:]:
            header, row = table.rows
            self.assertTrue(all(p.paragraph_format.keep_with_next for c in header.cells for p in c.paragraphs))
            self.assertIsNone(row.cells[0].paragraphs[0].paragraph_format.keep_with_next)
            self.assertIsNotNone(header._tr.find(f"{qn('w:trPr')}/{qn('w:tblHeader')}"))

    def test_lead_in_with_colon_stays_with_table_or_code(self):
        self.md("Kết quả:\n\n| a |\n|---|\n| 1 |\n\nChạy lệnh:\n\n```sql\nSELECT 1;\n```\n\nCâu thường:\n\nĐoạn sau.\n")
        keep = {p.text: p.paragraph_format.keep_with_next for p in self.build().paragraphs}
        self.assertIs(keep["Kết quả:"], True)
        self.assertIs(keep["Chạy lệnh:"], True)
        self.assertIsNone(keep["Câu thường:"])

    def test_member_labels_in_tables_become_names(self):
        self.md("| Đối tượng | Người làm |\n|---|---|\n| a | TV2 |\n| TV2 và TV3 | TV6 |\n| b | tên TV2 |\n\nCâu có TV2.\n")
        table = self.build().tables[-1]
        self.assertEqual([[c.text for c in r.cells] for r in table.rows[1:]],
                         [["a", "Người 2"], ["TV2 và TV3", "TV6"], ["b", "2"]])
        self.info(ma_nhom="N01", ma_lop="K66A",
                  thanh_vien=[{"ma_sv": "", "ho_ten": "", "phan_viec": "x"}] * 5)
        self.assertEqual(self.build().tables[-1].cell(1, 1).text, "TV2")

    def test_text_that_looks_like_syntax_is_accepted(self):
        self.md("-5 là số âm\n\n-1,5 cũng vậy\n\nnếu a<b và c>d thì `x`\n\n"
                "| Biểu thức | Nghĩa |\n|---|---|\n| `a | b` | phép `|` |\n")
        doc = self.build()
        texts = [p.text for p in doc.paragraphs]
        for text in ("-5 là số âm", "-1,5 cũng vậy", "nếu a<b và c>d thì x"):
            self.assertIn(text, texts)
        self.assertEqual([c.text for c in doc.tables[-1].rows[1].cells], ["a | b", "phép |"])

    def test_unclosed_code_in_table_cell_is_still_reported(self):
        self.md("| a | b |\n|---|---|\n| hở `mã | x |\n")
        code, log = self.run_build()
        self.assertEqual(code, 1, log)
        self.assertIn("1-1.md:3: dấu ` không khép", log)

    def test_table_without_leading_pipes_is_rejected(self):
        self.md("a | b\n---|---\n1 | 2\n")
        code, log = self.run_build()
        self.assertEqual(code, 1, log)
        self.assertIn("1-1.md:2", log)

    def test_include_mistakes_say_what_to_write(self):
        cases = {
            "{{sql:": ["{{sql:tv1/vw_product_list.sql}}", "{{sql:database/sql/tv1/vw_product_list}}",
                       "{{sql:tv1\\vw_product_list}}", "{{sql: tv1/x}}", "{{sql:tv1/x}} xong"],
            "![chú thích](img/ten.png)": ["![A](img/Screenshot (1).png)", "![A](img/a b.png)",
                                          "![A](img\\a.png)", "![A](./img/a.png)", "![A [1]](img/a.png)"]}
        hints = {"{{sql:": ("{{sql:tv1/tên}}", "đuôi .sql", "database/sql/", "dấu /"),
                 "![chú thích](img/ten.png)": ("![chú thích](img/ten.png)", "dấu cách", "( )", "chú thích không có ]")}
        for kind, lines in cases.items():
            for line in lines:
                with self.subTest(line=line):
                    self.md(line + "\n")
                    code, log = self.run_build()
                    self.assertEqual(code, 1, log)
                    for hint in hints[kind]:
                        self.assertIn(hint, log)

    def test_missing_content_file(self):
        (self.src / "noi-dung/ch3/3-2/tv3.md").rename(self.src / "noi-dung/ch3/3-2/tv3.md.txt")
        (self.src / "noi-dung/ch1/1-1.md").unlink()
        code, log = self.run_build("--nop")
        self.assertEqual(code, 1, log)
        self.assertIn("noi-dung/ch3/3-2/tv3.md", log)
        self.assertIn("noi-dung/ch1/1-1.md", log)
        text = self.all_text(self.build())
        self.assertIn("[CHƯA CÓ: noi-dung/ch3/3-2/tv3.md]", text)
        self.assertIn("[CHƯA CÓ: noi-dung/ch1/1-1.md]", text)

    def test_fourth_level_heading_in_toc(self):
        self.md("#### Bốn\n")
        doc = self.build()
        self.assertIn(("Heading 4", "Bốn"), [(p.style.name, p.text) for p in doc.paragraphs])
        # Word bỏ qua style tên "TOC 1" và dùng định dạng mặc định của nó
        self.assertEqual(doc.styles["toc 4"].element.name_val, "toc 4")
        self.assertIsNone(doc.styles["toc 4"].element.get(qn("w:customStyle")))
        self.assertIn('TOC \\o "1-4"', doc.element.body.xml.replace("&quot;", '"'))

    def test_header_says_draft_when_a_code_is_empty(self):
        for codes, expected in (((("N01", "K66A")), "Nhóm N01"), (("N01", ""), "BẢN NHÁP"),
                                (("", "K66A"), "BẢN NHÁP")):
            with self.subTest(codes=codes):
                self.info(ma_nhom=codes[0], ma_lop=codes[1])
                doc = self.build(name="N01_K66A_BaoCao.docx" if all(codes) else "BANNHAP_BaoCao.docx")
                self.assertIn("\t" + expected, doc.sections[0].header.paragraphs[0].text)

    def test_table_with_wrong_column_count(self):
        self.md("| a | b |\n|---|---|\n| 1 |\n")
        code, log = self.run_build()
        self.assertEqual(code, 1)
        self.assertIn("1-1.md:3", log)

    def test_table_rows_do_not_split_but_sql_listing_does(self):
        self.write("database/sql/tv1/a.sql", "SELECT 1;\nSELECT 2;\n")
        self.md("| a | b |\n|---|---|\n| 1 | 2 |\n\n{{sql:tv1/a}}\n")
        doc = self.build()
        listing = next(t for t in doc.tables if len(t.columns) == 1 and "SELECT 2;" in t.cell(0, 0).text)
        table = next(t for t in doc.tables if t.cell(0, 0).text == "a")
        cant_split = lambda row: row._tr.find(f"{qn('w:trPr')}/{qn('w:cantSplit')}") is not None
        self.assertEqual([cant_split(r) for r in table.rows], [True, True])
        self.assertEqual([cant_split(r) for r in listing.rows], [False])

    def test_empty_content_file_is_skipped(self):
        self.md("")
        self.md("# Hai\n", rel="ch1/1-2-1-1.md")
        doc = self.build()
        self.assertEqual([p.text for p in doc.paragraphs if p.style.name == "Heading 1"], ["Hai"])


class PictureWidthTests(BuildCase):
    def setUp(self):
        super().setUp()
        (self.src / "img").mkdir()
        (self.src / "img" / "a.png").write_bytes(PNG)

    def test_optional_width(self):
        self.md("![A](img/a.png){5cm}\n\n![B](img/a.png){12.25cm}\n\n![C](img/a.png){15.5cm}\n\n![D](img/a.png)\n")
        widths = [round(shape.width / 360000, 2) for shape in self.build("--nop").inline_shapes]
        self.assertEqual(widths, [5, 12.25, 15.5, 15.5])

    def test_anything_else_after_the_picture_is_an_error(self):
        for tail in ("{4.9cm}", "{15.6cm}", "{16cm}", "{12}", "{12 cm}", " {12cm}", "{12,5cm}", "{-12cm}",
                     "{12cm} chữ", "{12cm}{12cm}", "{12mm}", "{cm}", "{.5cm}", " chữ", "."):
            with self.subTest(tail=tail):
                self.md(f"# Một\n\n![A](img/a.png){tail}\n")
                code, log = self.run_build()
                self.assertEqual(code, 1, log)
                self.assertIn("1-1.md:3:", log)
                self.assertIn("{12cm}", log)


class LayoutTests(BuildCase):
    @staticmethod
    def cant_split(table):
        return table.rows[0]._tr.find(f"{qn('w:trPr')}/{qn('w:cantSplit')}") is not None

    def test_tab_in_any_table_row_is_rejected(self):
        for row, line in ((0, 3), (1, 4), (2, 5), (3, 6)):
            with self.subTest(row=row):
                rows = ["| a | b |", "|---|---|", "| 1 | 2 |", "| 3 | 4 |"]
                rows[row] = rows[row].replace(" | ", " |\t", 1).replace("|---|", "|---|\t")
                self.md("# Một\n\n" + "\n".join(rows) + "\n")
                code, log = self.run_build()
                self.assertEqual(code, 1, log)
                self.assertIn(f"1-1.md:{line}: dòng chứa ký tự tab", log)

    def test_general_syntax_with_placeholder_name_is_valid(self):
        self.write("database/sql/tv1/vw_that.sql", "SELECT 1;\n")
        sql = "CREATE OR ALTER VIEW dbo.ten_view AS\nSELECT * FROM dbo.vw_that;\nCREATE [OR ALTER] VIEW x.y"
        self.md(f"```sql\n{sql}\n```\n")
        self.assertEqual(self.code_blocks(self.build()), [sql])

    def test_label_paragraph_stays_with_next_block(self):
        self.md("**Mục đích**\n\nnội dung\n\n**Mã lệnh:**\n\n```sql\nSELECT 1;\n```\n\n"
                "**Kết quả chạy**\n\n| a |\n|---|\n| 1 |\n\n**Chú ý** đây là câu thường.\n\nhết\n")
        keep = {p.text: p.paragraph_format.keep_with_next for p in self.build().paragraphs}
        for label in ("Mục đích", "Mã lệnh:", "Kết quả chạy"):
            self.assertIs(keep[label], True, label)
        self.assertIsNone(keep["Chú ý đây là câu thường."])

    def test_short_sql_block_stays_on_one_page(self):
        short, long = ["SELECT 1;"] * 15, ["SELECT 2;"] * 16
        self.write("database/sql/tv1/a.sql", "SELECT 3;\n")
        self.md("```sql\n%s\n```\n\n```sql\n%s\n```\n\n{{sql:tv1/a}}\n" % ("\n".join(short), "\n".join(long)))
        tables = [t for t in self.build().tables if len(t.columns) == 1]
        self.assertEqual([self.cant_split(t) for t in tables], [True, False, False])

    def test_column_is_wide_enough_for_its_longest_word(self):
        prose = "mô tả rất dài " * 12
        self.md(f"| Đối tượng | Số phiếu | Thành tiền | Mô tả | Ghi chú |\n|---|---|---|---|---|\n"
                f"| `sp_report_import_export` | PN00046 | 174,000,000 | {prose} | {prose} |\n")
        code, log = self.run_build()
        self.assertEqual(code, 0, log)
        self.assertNotIn("Cảnh báo", log)
        table = Document(str(self.out / "N01_K66A_BaoCao.docx")).tables[-1]
        widths = [c.width.cm for c in table.columns]
        self.assertLessEqual(sum(widths), 16.01)
        # Consolas 9.5pt: 23 ký tự = 4.2 cm; Times 11.5pt: "174,000,000" = 1.83 cm; lề ô 0.38 cm
        self.assertGreaterEqual(widths[0], 4.55)
        self.assertGreaterEqual(widths[1], 2.0)
        self.assertGreaterEqual(widths[2], 2.2)
        self.assertNotIn("\u200b", table.rows[1].cells[0].text)

    def test_word_that_cannot_fit_wraps_at_underscore_and_warns(self):
        names = [f"`trg_import_receipts_update_{i}.dbo`" for i in range(5)]
        self.md("# Một\n\n| a | b | c | d | e |\n|---|---|---|---|---|\n| " + " | ".join(names) + " |\n")
        code, log = self.run_build()
        self.assertEqual(code, 0, log)
        self.assertIn("Cảnh báo: noi-dung/ch1/1-1.md:5:", log)
        cell = Document(str(self.out / "N01_K66A_BaoCao.docx")).tables[-1].rows[1].cells[0]
        self.assertIn("_\u200b", cell.text)
        self.assertEqual(cell.text.replace("\u200b", ""), "trg_import_receipts_update_0.dbo")

    def test_hyphenated_code_is_not_split_when_it_can_fit(self):
        self.md(f"| Mã | Mô tả |\n|---|---|\n| KHO-HANG-HA-NOI-0001 | {'mô tả rất dài ' * 12} |\n")
        code, log = self.run_build()
        self.assertNotIn("Cảnh báo", log)
        widths = [c.width.cm for c in Document(str(self.out / "N01_K66A_BaoCao.docx")).tables[-1].columns]
        self.assertGreaterEqual(widths[0], 5.0)

    def test_one_unfittable_word_does_not_squeeze_the_others(self):
        url = "`learn.microsoft.com/en-us/sql/relational-databases/security/authentication-access/database-level-roles`"
        self.md(f"| Số phiếu | Tên | Nguồn |\n|---|---|---|\n| PN00046 | StockMovements | {url} |\n")
        code, log = self.run_build()
        self.assertEqual(code, 0, log)
        self.assertEqual(log.count("Cảnh báo:"), 1, log)
        self.assertIn("1-1.md:3: cột 3", log)
        table = Document(str(self.out / "N01_K66A_BaoCao.docx")).tables[-1]
        widths = [c.width.cm for c in table.columns]
        self.assertGreaterEqual(widths[0], 2.0)
        self.assertGreaterEqual(widths[1], 2.9)  # "StockMovements" 11.5pt
        self.assertIn("/\u200b", table.rows[1].cells[2].text)

    def test_unfittable_url_leaves_room_for_a_text_column(self):
        url = "`learn.microsoft.com/en-us/sql/relational-databases/security/authentication-access/database-level-roles`"
        title = "Microsoft Learn, Database Level Roles, tài liệu về các vai trò cơ sở dữ liệu"
        self.md(f"| Số | Tài liệu | Địa chỉ |\n|---|---|---|\n| [1] | {title} | {url} |\n")
        widths = [c.width.cm for c in self.build().tables[-1].columns]
        self.assertGreaterEqual(widths[1], 5.0)
        self.assertGreaterEqual(widths[2], 5.0)

    def test_shorter_url_in_the_same_column_stays_whole(self):
        long = "`learn.microsoft.com/en-us/sql/relational-databases/security/authentication-access/database-level-roles`"
        short = "`csrc.nist.gov/glossary/term/discretionary_access_control`"  # khoảng 10.9 cm
        self.md(f"| Số | Tài liệu | Địa chỉ |\n|---|---|---|\n| [1] | Computer Security | {short} |\n"
                f"| [2] | Microsoft Learn | {long} |\n")
        code, log = self.run_build()
        self.assertEqual(code, 0, log)
        self.assertEqual(log.count("Cảnh báo:"), 1, log)
        self.assertIn("1-1.md:4: cột 3", log)

    def test_hyphen_in_table_word_does_not_break_the_line(self):
        self.md("| Nguồn | Ghi chú |\n|---|---|\n| NIST SP 800-162, `a-b` | x |\n\nNgoài bảng 800-162 giữ nguyên.\n")
        doc = self.build()
        cell = doc.tables[-1].rows[1].cells[0]
        self.assertEqual(cell.text, "NIST SP 800-162, a-b")  # chữ đọc ra không đổi
        self.assertEqual(len(cell._tc.findall(f".//{qn('w:noBreakHyphen')}")), 2)
        self.assertFalse([t.text for t in cell._tc.iter(qn("w:t")) if "-" in (t.text or "")])
        self.assertEqual(len(doc.element.body.findall(f".//{qn('w:noBreakHyphen')}")), 2)

    def test_paragraph_with_long_code_is_left_aligned(self):
        long = "UserController@index"
        self.md(f"`Msg 229: denied`\n\nMsg 50000: lỗi\n\nlệnh `{long}` chạy\n\n- gạch `{long}`\n\n"
                "câu thường `ngắn` Msg giữa câu\n")
        align = {p.text: p.alignment for p in self.build().paragraphs}
        for text in ("Msg 229: denied", "Msg 50000: lỗi", f"lệnh {long} chạy", f"gạch {long}"):
            self.assertEqual(align[text], WD_ALIGN_PARAGRAPH.LEFT, text)
        self.assertIsNone(align["câu thường ngắn Msg giữa câu"])


if __name__ == "__main__":
    unittest.main()
