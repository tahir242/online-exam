# The paper workbook (Excel)

Papers are imported from, and exported to, one `.xlsx` workbook. You can download a filled-in template from **Papers → Import → Download template**. The column list is defined in `app/Services/Papers/PaperWorkbook.php`; keep this document in step with it.

## Sheets

| Sheet | Required | Contents |
|---|---|---|
| `Paper` | For a new paper | Two columns, *Field* and *Value* |
| `Sections` | No | One row per section, in display order |
| `Questions` | Yes | One row per question, in paper order |
| `Guide` | No | Help text. It is ignored on import. |

### Paper

| Field | Notes |
|---|---|
| Code | Required for a new paper. It is unique together with the version. |
| Title | Required for a new paper |
| Description | Optional |
| Course code | Optional. It must match an existing course code. |
| Duration (minutes) | Whole minutes |
| Total marks | Must equal the marks of the questions. Sections with a pick count are taken into account. |
| Questions per candidate | Optional. This is a random subset per candidate. |
| Shuffle questions, Shuffle options | Yes or No |
| Instructions | Plain text or simple HTML |

### Sections

`Section` (name), `Instructions`, `Total marks` (optional; checked against the section's questions), `Pick count` (optional; this many questions are chosen at random for each candidate).

### Questions

| Column | Notes |
|---|---|
| No | The order of the questions |
| Section | The name of a section from the `Sections` sheet, or empty |
| Type | `mcq` (one answer), `mcq_multiple`, `short` or `long`. Aliases such as `single`, `multiple`, `saq`, `essay` and `laq` are accepted. |
| Question | Plain text or simple HTML. Write formulae as `\( E = mc^2 \)` (inline) or `\[ … \]` (display). |
| Marks, Negative marks | Marks for a correct answer, and marks deducted for a wrong MCQ answer |
| Option A … Option J | MCQ options. Give at least two and leave unused options empty. |
| Correct | MCQ only: one letter (`B`), or several letters for multiple answers (`A,C`) |
| Expected answer, Model answer, Marking scheme | The answer key for short and long questions. At least one is required. |
| Evaluation criteria | Guidance for examiners |
| Partial marks | `Yes` or `No` (short and long questions) |
| Explanation | Optional. Shown to staff, and to students after publication when answer review is enabled. |

All HTML is cleaned on import with the same allow-list as the editor (`App\Support\RichText`). Scripts, event handlers, styles and external resources are removed.

## Importing

1. Upload the workbook. Nothing is saved yet: the system checks every row and shows a preview with any errors.
2. Choose how to handle the data:
   - **Into an existing draft paper:** *append* the questions, or *replace* all of its questions. Replacing needs an extra confirmation, so existing questions are never overwritten silently.
   - **Duplicates** (the same type and the same question text as a question already in the paper) can be *skipped* or *imported anyway*.
3. Confirm. The import runs in one database transaction, so either every valid row is saved or nothing is.

Only draft papers that no candidate has seen can receive questions. To change an approved paper, create a new version first.

## Exporting

| Export | Contents | Who can download it |
|---|---|---|
| Questions | Paper details, sections and questions, without any answers | Staff with *Export papers* |
| Marks | Marks by question, by section and by type | Staff with *Export papers* |
| Answer key | Correct options and model answers | Staff with *Export papers* and *View and export answer keys* |
| Complete | A re-importable workbook that includes answer keys | Staff with *Export papers* and *View and export answer keys* |

Every export is recorded in the audit log.
