import csv
from collections import OrderedDict
from pathlib import Path

from docx import Document
from docx.enum.section import WD_SECTION_START
from docx.enum.text import WD_ALIGN_PARAGRAPH
from docx.oxml import OxmlElement
from docx.oxml.ns import qn
from docx.shared import Cm, Inches, Pt, RGBColor

from reportlab.lib import colors
from reportlab.lib.enums import TA_CENTER, TA_LEFT
from reportlab.lib.pagesizes import A4
from reportlab.lib.styles import ParagraphStyle, getSampleStyleSheet
from reportlab.lib.units import cm, inch
from reportlab.platypus import (
    BaseDocTemplate,
    Frame,
    KeepTogether,
    NextPageTemplate,
    PageBreak,
    PageTemplate,
    Paragraph,
    Spacer,
    Table,
    TableStyle,
)


ROOT = Path(__file__).resolve().parent
SOURCE_CSV = ROOT / "bnf_code_current_202605_version_90.csv"
BOOK_DOCX = ROOT / "BNF_Book.docx"
BOOK_PDF = ROOT / "BNF_Book.pdf"
TOC_DOCX = ROOT / "BNF_Table_of_Contents.docx"

REQUIRED_COLUMNS = [
    "YEAR_MONTH",
    "BNF_CHAPTER",
    "BNF_CHAPTER_CODE",
    "BNF_SECTION",
    "BNF_SECTION_CODE",
    "BNF_PARAGRAPH",
    "BNF_PARAGRAPH_CODE",
    "BNF_SUBPARAGRAPH",
    "BNF_SUBPARAGRAPH_CODE",
    "BNF_CHEMICAL_SUBSTANCE",
    "BNF_CHEMICAL_SUBSTANCE_CODE",
    "BNF_PRODUCT",
    "BNF_PRODUCT_CODE",
    "BNF_PRESENTATION",
    "BNF_PRESENTATION_CODE",
]


def clean(value):
    return (value or "").strip()


def code_title(code, title):
    return f"{code}  {title}" if code else title


def inspect_csv():
    if not SOURCE_CSV.exists():
        raise FileNotFoundError(f"CSV file not found: {SOURCE_CSV}")

    with SOURCE_CSV.open("r", newline="", encoding="utf-8-sig") as handle:
        reader = csv.DictReader(handle)
        fieldnames = reader.fieldnames or []

    missing = [column for column in REQUIRED_COLUMNS if column not in fieldnames]
    if missing:
        raise ValueError(f"Missing required CSV columns: {', '.join(missing)}")

    print("CSV columns:")
    for column in fieldnames:
        print(f"  - {column}")

    return fieldnames


def make_node(code, title):
    return {
        "code": code,
        "title": title,
        "children": OrderedDict(),
        "items": [],
    }


def build_hierarchy():
    chapters = OrderedDict()
    toc_rows = []
    toc_seen = set()
    seen_presentations = set()
    source_rows = 0

    with SOURCE_CSV.open("r", newline="", encoding="utf-8-sig") as handle:
        reader = csv.DictReader(handle)
        for row in reader:
            source_rows += 1
            chapter_key = (clean(row["BNF_CHAPTER_CODE"]), clean(row["BNF_CHAPTER"]))
            section_key = (clean(row["BNF_SECTION_CODE"]), clean(row["BNF_SECTION"]))
            paragraph_key = (clean(row["BNF_PARAGRAPH_CODE"]), clean(row["BNF_PARAGRAPH"]))
            subparagraph_key = (clean(row["BNF_SUBPARAGRAPH_CODE"]), clean(row["BNF_SUBPARAGRAPH"]))

            chapter = chapters.setdefault(chapter_key, make_node(*chapter_key))
            section = chapter["children"].setdefault(section_key, make_node(*section_key))
            paragraph = section["children"].setdefault(paragraph_key, make_node(*paragraph_key))
            subparagraph = paragraph["children"].setdefault(subparagraph_key, make_node(*subparagraph_key))

            path = [
                ("Chapter", 1, *chapter_key),
                ("Section", 2, *section_key),
                ("Paragraph", 3, *paragraph_key),
                ("Subparagraph", 4, *subparagraph_key),
            ]
            running = []
            for item_type, level, code, title in path:
                if not code and not title:
                    continue
                running.append((item_type, code, title))
                dedupe_key = tuple(running)
                if dedupe_key not in toc_seen:
                    toc_seen.add(dedupe_key)
                    toc_rows.append(
                        {
                            "level": level,
                            "type": item_type,
                            "code": code,
                            "title": title,
                        }
                    )

            presentation_code = clean(row["BNF_PRESENTATION_CODE"])
            if presentation_code in seen_presentations:
                continue
            seen_presentations.add(presentation_code)

            subparagraph["items"].append(
                {
                    "chemical_code": clean(row["BNF_CHEMICAL_SUBSTANCE_CODE"]),
                    "chemical": clean(row["BNF_CHEMICAL_SUBSTANCE"]),
                    "product_code": clean(row["BNF_PRODUCT_CODE"]),
                    "product": clean(row["BNF_PRODUCT"]),
                    "presentation_code": presentation_code,
                    "presentation": clean(row["BNF_PRESENTATION"]),
                }
            )

    return chapters, toc_rows, source_rows, len(seen_presentations)


def set_run(run, size, bold=False, italic=False, color="111111"):
    run.font.name = "Calibri"
    run._element.rPr.rFonts.set(qn("w:ascii"), "Calibri")
    run._element.rPr.rFonts.set(qn("w:hAnsi"), "Calibri")
    run._element.rPr.rFonts.set(qn("w:eastAsia"), "Calibri")
    run.font.size = Pt(size)
    run.bold = bold
    run.italic = italic
    run.font.color.rgb = RGBColor.from_string(color)


def set_page_number_footer(doc):
    section = doc.sections[0]
    footer = section.footer
    paragraph = footer.paragraphs[0]
    paragraph.alignment = WD_ALIGN_PARAGRAPH.CENTER
    run = paragraph.add_run()
    fld_begin = OxmlElement("w:fldChar")
    fld_begin.set(qn("w:fldCharType"), "begin")
    instr = OxmlElement("w:instrText")
    instr.set(qn("xml:space"), "preserve")
    instr.text = "PAGE"
    fld_sep = OxmlElement("w:fldChar")
    fld_sep.set(qn("w:fldCharType"), "separate")
    text = OxmlElement("w:t")
    text.text = "1"
    fld_end = OxmlElement("w:fldChar")
    fld_end.set(qn("w:fldCharType"), "end")
    run._r.append(fld_begin)
    run._r.append(instr)
    run._r.append(fld_sep)
    run._r.append(text)
    run._r.append(fld_end)
    run.font.size = Pt(9)
    run.font.color.rgb = RGBColor.from_string("666666")


def configure_docx(doc):
    section = doc.sections[0]
    section.page_width = Cm(21)
    section.page_height = Cm(29.7)
    section.top_margin = Inches(1)
    section.right_margin = Inches(1)
    section.bottom_margin = Inches(1)
    section.left_margin = Inches(1)
    section.header_distance = Inches(0.45)
    section.footer_distance = Inches(0.45)

    normal = doc.styles["Normal"]
    normal.font.name = "Calibri"
    normal._element.rPr.rFonts.set(qn("w:ascii"), "Calibri")
    normal._element.rPr.rFonts.set(qn("w:hAnsi"), "Calibri")
    normal._element.rPr.rFonts.set(qn("w:eastAsia"), "Calibri")
    normal.font.size = Pt(11)
    normal.paragraph_format.space_after = Pt(4)
    normal.paragraph_format.line_spacing = 1.08

    styles = [
        ("Heading 1", 20, "0B2545", 12, 8),
        ("Heading 2", 14, "1F4D78", 8, 4),
        ("Heading 3", 12, "2E74B5", 6, 3),
        ("Heading 4", 11, "4F5C62", 4, 2),
    ]
    for style_name, size, color, before, after in styles:
        style = doc.styles[style_name]
        style.font.name = "Calibri"
        style._element.rPr.rFonts.set(qn("w:ascii"), "Calibri")
        style._element.rPr.rFonts.set(qn("w:hAnsi"), "Calibri")
        style._element.rPr.rFonts.set(qn("w:eastAsia"), "Calibri")
        style.font.size = Pt(size)
        style.font.color.rgb = RGBColor.from_string(color)
        style.font.bold = True
        style.paragraph_format.space_before = Pt(before)
        style.paragraph_format.space_after = Pt(after)
        style.paragraph_format.keep_with_next = True

    set_page_number_footer(doc)


def add_docx_title_page(doc, source_rows, presentation_count, toc_count):
    title = doc.add_paragraph()
    title.alignment = WD_ALIGN_PARAGRAPH.CENTER
    title.paragraph_format.space_before = Pt(140)
    title.paragraph_format.space_after = Pt(10)
    run = title.add_run("BNF Code Book")
    set_run(run, 30, True, False, "0B2545")

    subtitle = doc.add_paragraph()
    subtitle.alignment = WD_ALIGN_PARAGRAPH.CENTER
    subtitle.paragraph_format.space_after = Pt(24)
    run = subtitle.add_run("Printable A4 reference generated from the BNF main CSV")
    set_run(run, 13, False, False, "4F5C62")

    meta = doc.add_paragraph()
    meta.alignment = WD_ALIGN_PARAGRAPH.CENTER
    set_run(meta.add_run(f"Source rows: {source_rows:,}  |  Presentations: {presentation_count:,}  |  Contents headings: {toc_count:,}"), 10, False, False, "666666")
    doc.add_page_break()


def add_docx_toc(doc, toc_rows, page_break_after=True):
    heading = doc.add_paragraph(style="Heading 1")
    set_run(heading.add_run("Table of Contents"), 20, True, False, "0B2545")

    for row in toc_rows:
        level = row["level"]
        paragraph = doc.add_paragraph()
        paragraph.paragraph_format.space_after = Pt(1)
        paragraph.paragraph_format.line_spacing = 1.0
        paragraph.paragraph_format.left_indent = Inches((level - 1) * 0.25)

        if level == 1:
            set_run(paragraph.add_run(code_title(row["code"], row["title"])), 12, True, False, "1F4D78")
        elif level == 2:
            set_run(paragraph.add_run(code_title(row["code"], row["title"])), 10.5, True, False, "111111")
        elif level == 3:
            set_run(paragraph.add_run(code_title(row["code"], row["title"])), 10, False, False, "222222")
        else:
            set_run(paragraph.add_run(code_title(row["code"], row["title"])), 9.5, False, False, "555555")

    if page_break_after:
        doc.add_page_break()


def add_docx_book_body(doc, chapters):
    first_chapter = True
    for chapter in chapters.values():
        if not first_chapter:
            doc.add_page_break()
        first_chapter = False

        p = doc.add_paragraph(style="Heading 1")
        set_run(p.add_run(code_title(chapter["code"], chapter["title"])), 20, True, False, "0B2545")

        for section in chapter["children"].values():
            p = doc.add_paragraph(style="Heading 2")
            set_run(p.add_run(code_title(section["code"], section["title"])), 14, True, False, "1F4D78")

            for paragraph_node in section["children"].values():
                p = doc.add_paragraph(style="Heading 3")
                set_run(p.add_run(code_title(paragraph_node["code"], paragraph_node["title"])), 12, True, False, "2E74B5")

                for subparagraph in paragraph_node["children"].values():
                    p = doc.add_paragraph(style="Heading 4")
                    set_run(p.add_run(code_title(subparagraph["code"], subparagraph["title"])), 11, True, False, "4F5C62")

                    last_chemical = None
                    last_product = None
                    for item in subparagraph["items"]:
                        chemical_key = (item["chemical_code"], item["chemical"])
                        product_key = (item["product_code"], item["product"])
                        if chemical_key != last_chemical:
                            last_chemical = chemical_key
                            last_product = None
                            p = doc.add_paragraph()
                            p.paragraph_format.left_indent = Inches(0.28)
                            p.paragraph_format.space_before = Pt(2)
                            set_run(p.add_run(code_title(item["chemical_code"], item["chemical"])), 10, True, False, "111111")

                        if product_key != last_product:
                            last_product = product_key
                            p = doc.add_paragraph()
                            p.paragraph_format.left_indent = Inches(0.45)
                            p.paragraph_format.space_after = Pt(1)
                            set_run(p.add_run(code_title(item["product_code"], item["product"])), 9.5, True, True, "333333")

                        p = doc.add_paragraph()
                        p.paragraph_format.left_indent = Inches(0.68)
                        p.paragraph_format.first_line_indent = Inches(-0.12)
                        p.paragraph_format.space_after = Pt(0)
                        set_run(p.add_run(f"{item['presentation_code']}  "), 8.5, False, False, "6F7D88")
                        set_run(p.add_run(item["presentation"]), 8.5, False, False, "111111")


def write_toc_docx(toc_rows):
    doc = Document()
    configure_docx(doc)
    title = doc.add_paragraph()
    title.alignment = WD_ALIGN_PARAGRAPH.CENTER
    title.paragraph_format.space_after = Pt(12)
    set_run(title.add_run("BNF Table of Contents"), 24, True, False, "0B2545")
    add_docx_toc(doc, toc_rows, page_break_after=False)
    doc.save(TOC_DOCX)


def write_book_docx(chapters, toc_rows, source_rows, presentation_count):
    doc = Document()
    configure_docx(doc)
    add_docx_title_page(doc, source_rows, presentation_count, len(toc_rows))
    add_docx_toc(doc, toc_rows, page_break_after=True)
    add_docx_book_body(doc, chapters)
    doc.save(BOOK_DOCX)


def pdf_styles():
    styles = getSampleStyleSheet()
    return {
        "title": ParagraphStyle("BookTitle", parent=styles["Title"], fontName="Helvetica-Bold", fontSize=30, leading=36, alignment=TA_CENTER, textColor=colors.HexColor("#0B2545"), spaceAfter=14),
        "subtitle": ParagraphStyle("Subtitle", parent=styles["Normal"], fontName="Helvetica", fontSize=13, leading=18, alignment=TA_CENTER, textColor=colors.HexColor("#4F5C62"), spaceAfter=24),
        "meta": ParagraphStyle("Meta", parent=styles["Normal"], fontName="Helvetica", fontSize=9, leading=12, alignment=TA_CENTER, textColor=colors.HexColor("#666666"), spaceAfter=20),
        "toc_title": ParagraphStyle("TocTitle", parent=styles["Heading1"], fontName="Helvetica-Bold", fontSize=20, leading=24, textColor=colors.HexColor("#0B2545"), spaceAfter=12),
        "toc1": ParagraphStyle("Toc1", parent=styles["Normal"], fontName="Helvetica-Bold", fontSize=10.5, leading=13, leftIndent=0, spaceAfter=1, textColor=colors.HexColor("#1F4D78")),
        "toc2": ParagraphStyle("Toc2", parent=styles["Normal"], fontName="Helvetica-Bold", fontSize=9.5, leading=11.5, leftIndent=14, spaceAfter=1),
        "toc3": ParagraphStyle("Toc3", parent=styles["Normal"], fontName="Helvetica", fontSize=9, leading=10.5, leftIndent=28, spaceAfter=1),
        "toc4": ParagraphStyle("Toc4", parent=styles["Normal"], fontName="Helvetica", fontSize=8.5, leading=10, leftIndent=42, spaceAfter=1, textColor=colors.HexColor("#555555")),
        "chapter": ParagraphStyle("Chapter", parent=styles["Heading1"], fontName="Helvetica-Bold", fontSize=20, leading=25, textColor=colors.HexColor("#0B2545"), spaceAfter=12),
        "section": ParagraphStyle("Section", parent=styles["Heading2"], fontName="Helvetica-Bold", fontSize=14, leading=18, textColor=colors.HexColor("#1F4D78"), spaceBefore=6, spaceAfter=5),
        "paragraph": ParagraphStyle("ParagraphHeading", parent=styles["Heading3"], fontName="Helvetica-Bold", fontSize=12, leading=15, textColor=colors.HexColor("#2E74B5"), spaceBefore=4, spaceAfter=3),
        "subparagraph": ParagraphStyle("SubparagraphHeading", parent=styles["Heading4"], fontName="Helvetica-Bold", fontSize=10.5, leading=13, textColor=colors.HexColor("#4F5C62"), spaceBefore=3, spaceAfter=2),
        "chemical": ParagraphStyle("Chemical", parent=styles["Normal"], fontName="Helvetica-Bold", fontSize=9.2, leading=11.2, leftIndent=16, spaceBefore=2, spaceAfter=1),
        "product": ParagraphStyle("Product", parent=styles["Normal"], fontName="Helvetica-BoldOblique", fontSize=8.7, leading=10.4, leftIndent=28, spaceAfter=0, textColor=colors.HexColor("#333333")),
        "presentation": ParagraphStyle("Presentation", parent=styles["Normal"], fontName="Helvetica", fontSize=8.2, leading=9.8, leftIndent=42, firstLineIndent=-8, spaceAfter=0),
    }


def footer(canvas, doc):
    canvas.saveState()
    canvas.setFont("Helvetica", 8)
    canvas.setFillColor(colors.HexColor("#666666"))
    canvas.drawCentredString(A4[0] / 2, 1.25 * cm, str(canvas.getPageNumber()))
    canvas.restoreState()


def write_book_pdf(chapters, toc_rows, source_rows, presentation_count):
    doc = BaseDocTemplate(
        str(BOOK_PDF),
        pagesize=A4,
        leftMargin=inch,
        rightMargin=inch,
        topMargin=inch,
        bottomMargin=inch,
    )
    frame = Frame(doc.leftMargin, doc.bottomMargin, doc.width, doc.height, id="normal")
    template = PageTemplate(id="book", frames=[frame], onPage=footer)
    doc.addPageTemplates([template])
    styles = pdf_styles()
    story = []

    story.append(Spacer(1, 5.5 * cm))
    story.append(Paragraph("BNF Code Book", styles["title"]))
    story.append(Paragraph("Printable A4 reference generated from the BNF main CSV", styles["subtitle"]))
    story.append(Paragraph(f"Source rows: {source_rows:,} &nbsp; | &nbsp; Presentations: {presentation_count:,} &nbsp; | &nbsp; Contents headings: {len(toc_rows):,}", styles["meta"]))
    story.append(PageBreak())

    story.append(Paragraph("Table of Contents", styles["toc_title"]))
    for row in toc_rows:
        story.append(Paragraph(code_title(row["code"], row["title"]), styles[f"toc{row['level']}"]))
    story.append(PageBreak())

    for chapter in chapters.values():
        story.append(Paragraph(code_title(chapter["code"], chapter["title"]), styles["chapter"]))
        for section in chapter["children"].values():
            story.append(Paragraph(code_title(section["code"], section["title"]), styles["section"]))
            for paragraph_node in section["children"].values():
                story.append(Paragraph(code_title(paragraph_node["code"], paragraph_node["title"]), styles["paragraph"]))
                for subparagraph in paragraph_node["children"].values():
                    story.append(Paragraph(code_title(subparagraph["code"], subparagraph["title"]), styles["subparagraph"]))
                    last_chemical = None
                    last_product = None
                    for item in subparagraph["items"]:
                        chemical_key = (item["chemical_code"], item["chemical"])
                        product_key = (item["product_code"], item["product"])
                        if chemical_key != last_chemical:
                            last_chemical = chemical_key
                            last_product = None
                            story.append(Paragraph(code_title(item["chemical_code"], item["chemical"]), styles["chemical"]))
                        if product_key != last_product:
                            last_product = product_key
                            story.append(Paragraph(code_title(item["product_code"], item["product"]), styles["product"]))
                        story.append(Paragraph(code_title(item["presentation_code"], item["presentation"]), styles["presentation"]))
        story.append(PageBreak())

    if story and isinstance(story[-1], PageBreak):
        story.pop()

    doc.build(story)


def main():
    inspect_csv()
    chapters, toc_rows, source_rows, presentation_count = build_hierarchy()
    write_toc_docx(toc_rows)
    write_book_docx(chapters, toc_rows, source_rows, presentation_count)
    write_book_pdf(chapters, toc_rows, source_rows, presentation_count)
    print(f"Wrote {BOOK_DOCX}")
    print(f"Wrote {BOOK_PDF}")
    print(f"Wrote {TOC_DOCX}")
    print(f"Source rows: {source_rows:,}")
    print(f"Presentations: {presentation_count:,}")
    print(f"TOC headings: {len(toc_rows):,}")


if __name__ == "__main__":
    main()
