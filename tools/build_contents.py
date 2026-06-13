import csv
from pathlib import Path

from docx import Document
from docx.enum.section import WD_SECTION_START
from docx.enum.text import WD_ALIGN_PARAGRAPH
from docx.oxml import OxmlElement
from docx.oxml.ns import qn
from docx.shared import Inches, Pt, RGBColor


ROOT = Path(__file__).resolve().parents[1]
SOURCE_CSV = ROOT / "bnf_code_current_202605_version_90.csv"
OUT_CSV = ROOT / "contents.csv"
OUT_DOCX = ROOT / "contents.docx"

LEVELS = [
    ("chapter", 1, "BNF_CHAPTER_CODE", "BNF_CHAPTER"),
    ("section", 2, "BNF_SECTION_CODE", "BNF_SECTION"),
    ("paragraph", 3, "BNF_PARAGRAPH_CODE", "BNF_PARAGRAPH"),
    ("subparagraph", 4, "BNF_SUBPARAGRAPH_CODE", "BNF_SUBPARAGRAPH"),
]

LEVEL_LABELS = {
    "chapter": "Chapter",
    "section": "Section",
    "paragraph": "Paragraph",
    "subparagraph": "Subparagraph",
}


def read_contents():
    rows = []
    seen = set()

    with SOURCE_CSV.open("r", newline="", encoding="utf-8-sig") as handle:
        reader = csv.DictReader(handle)
        for source_row in reader:
            path_bits = []
            parent_codes = {}

            for item_type, level, code_column, title_column in LEVELS:
                code = (source_row.get(code_column) or "").strip()
                title = (source_row.get(title_column) or "").strip()
                if not code and not title:
                    continue

                path_bits.append((item_type, code, title))
                key = tuple(path_bits)
                if key in seen:
                    parent_codes[item_type] = code
                    continue

                seen.add(key)
                indent = "    " * (level - 1)
                contents_line = f"{indent}{code}  {title}" if code else f"{indent}{title}"
                rows.append(
                    {
                        "level": level,
                        "type": LEVEL_LABELS[item_type],
                        "code": code,
                        "title": title,
                        "contents_line": contents_line,
                        "chapter_code": parent_codes.get("chapter", code if item_type == "chapter" else ""),
                        "section_code": parent_codes.get("section", code if item_type == "section" else ""),
                        "paragraph_code": parent_codes.get("paragraph", code if item_type == "paragraph" else ""),
                        "subparagraph_code": code if item_type == "subparagraph" else "",
                    }
                )
                parent_codes[item_type] = code

    return rows


def write_csv(rows):
    fieldnames = [
        "level",
        "type",
        "code",
        "title",
        "contents_line",
        "chapter_code",
        "section_code",
        "paragraph_code",
        "subparagraph_code",
    ]
    with OUT_CSV.open("w", newline="", encoding="utf-8") as handle:
        writer = csv.DictWriter(handle, fieldnames=fieldnames)
        writer.writeheader()
        writer.writerows(rows)


def set_cell_shading(cell, fill):
    tc_pr = cell._tc.get_or_add_tcPr()
    shd = tc_pr.find(qn("w:shd"))
    if shd is None:
        shd = OxmlElement("w:shd")
        tc_pr.append(shd)
    shd.set(qn("w:fill"), fill)


def set_bottom_border(paragraph, color="D9E2F3", size="8"):
    p_pr = paragraph._p.get_or_add_pPr()
    p_bdr = p_pr.find(qn("w:pBdr"))
    if p_bdr is None:
        p_bdr = OxmlElement("w:pBdr")
        p_pr.append(p_bdr)
    bottom = p_bdr.find(qn("w:bottom"))
    if bottom is None:
        bottom = OxmlElement("w:bottom")
        p_bdr.append(bottom)
    bottom.set(qn("w:val"), "single")
    bottom.set(qn("w:sz"), size)
    bottom.set(qn("w:space"), "4")
    bottom.set(qn("w:color"), color)


def set_run(run, size, bold=False, color="111111"):
    run.font.name = "Calibri"
    run._element.rPr.rFonts.set(qn("w:eastAsia"), "Calibri")
    run.font.size = Pt(size)
    run.bold = bold
    run.font.color.rgb = RGBColor.from_string(color)


def configure_document(doc):
    section = doc.sections[0]
    section.page_width = Inches(8.5)
    section.page_height = Inches(11)
    section.top_margin = Inches(1)
    section.right_margin = Inches(1)
    section.bottom_margin = Inches(1)
    section.left_margin = Inches(1)
    section.header_distance = Inches(0.492)
    section.footer_distance = Inches(0.492)

    styles = doc.styles
    normal = styles["Normal"]
    normal.font.name = "Calibri"
    normal._element.rPr.rFonts.set(qn("w:eastAsia"), "Calibri")
    normal.font.size = Pt(10)
    normal.paragraph_format.space_after = Pt(3)
    normal.paragraph_format.line_spacing = 1.05

    for style_name, size, color, before, after in [
        ("Heading 1", 15, "2E74B5", 12, 6),
        ("Heading 2", 12, "2E74B5", 5, 2),
        ("Heading 3", 10.5, "1F4D78", 2, 1),
    ]:
        style = styles[style_name]
        style.font.name = "Calibri"
        style._element.rPr.rFonts.set(qn("w:eastAsia"), "Calibri")
        style.font.size = Pt(size)
        style.font.color.rgb = RGBColor.from_string(color)
        style.font.bold = True
        style.paragraph_format.space_before = Pt(before)
        style.paragraph_format.space_after = Pt(after)
        style.paragraph_format.keep_with_next = True


def add_footer(doc):
    footer = doc.sections[0].footer
    paragraph = footer.paragraphs[0]
    paragraph.alignment = WD_ALIGN_PARAGRAPH.RIGHT
    run = paragraph.add_run("BNF Contents")
    set_run(run, 8, False, "666666")


def add_title_page(doc, rows):
    title = doc.add_paragraph()
    title.paragraph_format.space_after = Pt(2)
    run = title.add_run("BNF Code Contents")
    set_run(run, 24, True, "0B2545")

    subtitle = doc.add_paragraph()
    subtitle.paragraph_format.space_after = Pt(8)
    run = subtitle.add_run("Book-style table of contents generated from bnf_code_current_202605_version_90.csv")
    set_run(run, 10, False, "4F5C62")
    set_bottom_border(subtitle)

    counts = {
        "Chapters": sum(1 for row in rows if row["type"] == "Chapter"),
        "Sections": sum(1 for row in rows if row["type"] == "Section"),
        "Paragraphs": sum(1 for row in rows if row["type"] == "Paragraph"),
        "Subparagraphs": sum(1 for row in rows if row["type"] == "Subparagraph"),
    }

    table = doc.add_table(rows=1, cols=4)
    table.autofit = False
    for idx, (label, value) in enumerate(counts.items()):
        cell = table.rows[0].cells[idx]
        set_cell_shading(cell, "E8EEF5")
        p = cell.paragraphs[0]
        p.alignment = WD_ALIGN_PARAGRAPH.CENTER
        value_run = p.add_run(f"{value}\n")
        set_run(value_run, 14, True, "1F4D78")
        label_run = p.add_run(label)
        set_run(label_run, 8, True, "4F5C62")

    doc.add_paragraph()


def add_contents(doc, rows):
    current_chapter = None

    for row in rows:
        item_type = row["type"]
        code = row["code"]
        title = row["title"]

        if item_type == "Chapter":
            if current_chapter is not None:
                doc.add_paragraph()
            current_chapter = code
            paragraph = doc.add_paragraph(style="Heading 1")
            paragraph.paragraph_format.keep_with_next = True
            run = paragraph.add_run(f"{code}  {title}" if code else title)
            set_run(run, 15, True, "2E74B5")
            continue

        paragraph = doc.add_paragraph()
        paragraph.paragraph_format.space_after = Pt(1)
        paragraph.paragraph_format.line_spacing = 1.05

        if item_type == "Section":
            paragraph.paragraph_format.left_indent = Inches(0.15)
            paragraph.paragraph_format.keep_with_next = True
            code_run = paragraph.add_run(f"{code}  ")
            set_run(code_run, 9.5, True, "1F4D78")
            title_run = paragraph.add_run(title)
            set_run(title_run, 9.5, True, "111111")
        elif item_type == "Paragraph":
            paragraph.paragraph_format.left_indent = Inches(0.38)
            code_run = paragraph.add_run(f"{code}  ")
            set_run(code_run, 9, False, "1F4D78")
            title_run = paragraph.add_run(title)
            set_run(title_run, 9, False, "111111")
        else:
            paragraph.paragraph_format.left_indent = Inches(0.62)
            code_run = paragraph.add_run(f"{code}  ")
            set_run(code_run, 8.5, False, "6F7D88")
            title_run = paragraph.add_run(title)
            set_run(title_run, 8.5, False, "333333")


def write_docx(rows):
    doc = Document()
    configure_document(doc)
    add_footer(doc)
    add_title_page(doc, rows)
    add_contents(doc, rows)
    doc.save(OUT_DOCX)


def main():
    rows = read_contents()
    write_csv(rows)
    write_docx(rows)
    print(f"Wrote {OUT_CSV}")
    print(f"Wrote {OUT_DOCX}")
    print(f"Rows: {len(rows)}")


if __name__ == "__main__":
    main()
