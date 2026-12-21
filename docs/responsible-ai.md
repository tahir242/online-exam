# Responsible use of generative AI

How this examination system uses generative AI, what people decide, what is recorded, and how this relates to the EU AI Act (Regulation (EU) 2024/1689).

| | |
|---|---|
| Describes | The code as of 19 December 2026 (AI features under *Unreleased* in the [changelog](../CHANGELOG.md)) |
| Audience | Examination management, examiners, paper authors, data protection and legal staff |
| Legal status | Technical documentation. It is not legal advice, a conformity assessment or a declaration of compliance. |

Statements about the system describe behaviour that exists in the code. Controls that do **not** exist yet are marked **Gap** and collected in [section 8](#8-open-actions).

## 1. Purpose and scope

Both AI features are off by default. An administrator with the `settings.manage` permission switches on a provider and each feature separately under *Settings → AI*.

| Feature | What the AI does | What it cannot do |
|---|---|---|
| **Paper and question generation** | 1. Reads the author's instructions and proposes a paper setup. 2. Writes draft questions with answer keys and marking schemes, in small batches, for the setup the author confirmed. | Add a question to a paper, approve a paper or schedule an examination |
| **Suggested marks** | Compares a short or long written answer with the question's answer key. Proposes marks, marks per criterion, a rationale and a confidence value. | Save or change a mark, or verify, approve or publish a result |

**What the AI is not used for**

- **No AI-decided grades.** A suggestion is stored apart from the marks. Only an examiner saving the marks changes a score.
- **No emotion recognition.** No feature infers emotions, stress, attention or intent.
- **No biometric identification or categorisation.** No face recognition is done.
- **No profiling** of candidates by the generative AI features. Each answer is assessed alone, without the candidate's history or other results.

**Related functions that do not use generative AI**

- **Objective questions** are scored by fixed rules from the answer key. With the *Instant* result policy, a result scored entirely this way is published without human approval. An attempt with any examiner-saved mark is not published instantly.
- **Camera monitoring** is optional per examination. It uses small vision models in the candidate's browser to report no face, several faces, the head turned away, or a phone, book or laptop. It does not recognise faces or emotions. Alerts count towards the examination's activity policy, which can be set to act automatically. It matters for the AI Act: see [section 4](#4-eu-ai-act-classification-and-compliance-mapping).

## 2. Transparency and disclosure

| Audience | What they are shown today | Status |
|---|---|---|
| **Paper authors** | Pages titled "Generate with AI"; the provider and model, chosen before generating and shown on the draft; a warning that AI can state wrong facts and mark wrong answers as correct; the instructions given to the AI | Implemented |
| **Examiners** | A separate panel headed "AI suggestion" with marks, confidence, rationale, criteria, provider and model, and the note "Not scored until you save". After saving, a line states what the AI suggested and whether the examiner saved the same or different marks. | Implemented |
| **Administrators** | What each feature sends to the provider (*Settings → AI*), and the AI events in the audit log | Implemented |
| **Paper reviewers** | Nothing on the paper or its questions says that AI drafted them. The origin is found only through the audit event `paper.ai_generated`, which needs `audit.view`. | **Gap** |
| **Examinees** | Nothing in the examination instructions, result or answer sheet says that AI drafted questions or assisted marking. An examiner's comment is shown, but not that AI was involved. | **Gap** |

Until the examinee notice is built, the institution should inform candidates by other means, for example in the examination regulations or the examination's own instructions text. Suggested wording:

> Some questions in this examination may have been drafted with the help of artificial intelligence (AI) and were reviewed by staff. AI may suggest marks for written answers. An examiner decides every mark for a written answer. You may ask how AI was used in marking your answers.

## 3. Human oversight

```mermaid
flowchart TD
    subgraph Paper
        A[Author writes instructions] --> B[AI proposes a setup]
        B --> C[Author checks and corrects the setup]
        C --> D[AI drafts questions]
        D --> E[Author selects questions]
        E --> F[Draft paper: author edits]
        F --> G{Reviewer decides}
        G -->|Return with comment| F
        G -->|Approve| H[Paper can be scheduled]
    end
    subgraph Marking
        J[Examiner asks for suggestions] --> K[AI suggests marks, rationale and confidence]
        K --> L{Examiner decides}
        L -->|Same or different marks| M[Examiner saves the marks]
        L -->|Dismiss| N[Examiner marks unaided]
        N --> M
        M --> O[Result workflow]
    end
```

**Papers**

- The author sees every generated question, clears unwanted ones, and can edit the rest after they are added. Keys are shown only to people with the `papers.keys` permission; an author without it cannot check them, so someone who has it must.
- Questions go only into a paper in *Draft* status. The paper then follows the same submission, validation and approval steps as a handwritten paper.
- Approval needs the `papers.approve` permission. An examination can be scheduled and delivered only with an approved paper.

**Marks**

- Suggestions are made only when an examiner asks, and only for submitted written answers that have an answer key. Examiners can ask only for examinations they are assigned to; moderators can ask for all.
- "Use these marks" only fills in the marks field. The examiner must still save. The button is not offered when the marks are not supported by the answer.
- Confidence below 60% is shown as "check closely".
- Marks on approved or published results are locked until the result is re-opened.

**Limits of the present controls**

- The system does not require the author and the approver of a paper, or the marker and the approver of a result, to be different people. The institution must set this through roles and procedure.
- Verification and approval before publication are enforced only with the *After verification* result policy. Use that policy for examinations with AI-assisted marking.
- The suggestion is visible before the examiner enters marks, so it can influence them (automation bias). Examiners should read the answer first. The system does not enforce this.

## 4. EU AI Act classification and compliance mapping

**Whether the Act applies.** Under Article 2, the Act covers providers placing AI systems on the market or putting them into service in the Union, deployers established or located in the Union, and providers and deployers in third countries whose system's output is used in the Union. Legal staff must decide whether this applies to the installation. An institution that adapts this software and puts it into service under its own name may be a *provider* as well as a *deployer*; provider obligations are wider than those listed here.

### Risk classification

| Function | Assessment | Basis |
|---|---|---|
| **Suggested marks** | Treated as **high-risk** | Annex III, point 3(b): systems intended to evaluate learning outcomes |
| **Camera monitoring** | Treated as **high-risk** when switched on | Annex III, point 3(d): monitoring and detecting prohibited behaviour of students during tests |
| **Paper and question generation** | Not itself listed in Annex III, because it drafts material and does not evaluate a person. Legal staff should confirm. | Annex III, point 3 |

Article 6(3) exempts some Annex III systems, for example those that only perform a preparatory task. This document does **not** rely on that exemption, because suggested marks can influence a grade. Relying on it would need a documented assessment and registration (Article 6(4)).

### Timeline

The 2026 Digital Omnibus on AI (Regulation (EU) 2026/1744) changed some dates.

| Provision | Applies from |
|---|---|
| Article 4 (AI literacy) and Article 5(1)(f) (emotion inference in education) | 2 February 2025 |
| Article 50 (transparency) | 2 August 2026. A transition period to 2 December 2026 is reported for marking under Article 50(2) by systems already on the market. |
| Article 86 (right to explanation) | 2 August 2026 under the general rule in Article 113; it is not among the postponed provisions. Legal staff should confirm how it works before the high-risk rules apply. |
| High-risk obligations for Annex III systems, including Article 26 for deployers | **2 December 2027** (originally 2 August 2026) |

### Compliance mapping

| Provision | Requirement in brief | Position in this system |
|---|---|---|
| **Art. 4** | Take measures to support the AI literacy of staff who use AI. The amended text does not require a guaranteed level. | Warnings and guidance are shown in the interface. Training and its records are organisational. **Gap** |
| **Art. 5(1)(f)** | No inferring of emotions in education institutions, except for medical or safety reasons | **Not done.** Camera monitoring uses face counts, head angle and object labels only. |
| **Art. 14, 26(2)** | Effective human oversight by competent, trained people with authority | The decision points in section 3 are enforced in code. Appointing and training people is organisational. |
| **Art. 12, 26(6)** | Automatic logs, kept for at least six months | Partly met: see [section 5](#5-audit-logging-and-traceability) |
| **Art. 26(11)** | Tell people that a high-risk system assists in decisions about them | Camera monitoring: a notice with consent is shown before the examination, but it does not call the system AI. Suggested marks: **Gap** |
| **Art. 50(1)** | Tell people when they interact directly with an AI system | Candidates do not interact with the generative AI. Staff pages name it. |
| **Art. 50(2)** | Providers mark generated content in a machine-readable way | The application adds no machine-readable marking to questions or exports. Legal staff should decide whether the duty applies here. **Gap** |
| **Art. 50(4)** | Disclose AI-generated text published to inform the public on matters of public interest | Unlikely to apply to examination questions. Human review with editorial responsibility is also an exception. |
| **Art. 86** | Explain the role of AI in certain decisions based on high-risk systems | The data for an explanation is stored, but there is no request process. **Gap** |
| **Art. 9–11, 13, 15, 17, 43, 49; Art. 27** | Risk management, data governance, documentation, accuracy, quality management, conformity assessment, registration; fundamental rights impact assessment where required | Not covered by the software or this document. Assign responsibility before 2 December 2027. **Gap** |

### AI literacy for staff

Before access is given, authors and examiners should understand: that a fluent answer can be wrong; that confidence is the model's own estimate; how to check evidence against the answer; automation bias; what must not be typed into instructions; and how to report a problem.

## 5. Audit logging and traceability

Records are kept in the database. There is no separate log of each provider call.

| Information | Question generation | Suggested marks |
|---|---|---|
| **Prompt** | The author's instructions, word for word. The full text sent in each call is not stored. | Not stored. It is built from the question, its key and the answer, which are stored but can change. |
| **Normalised blueprint** | Yes: paper details, sections, counts, marks, difficulty and topics as confirmed by the author | Not applicable |
| **Provider and model** | Yes | Yes |
| **Timestamps and tokens** | Request, last update, completion; token totals for the draft | Request, last update, examiner's decision; tokens |
| **Output** | Accepted questions with keys. Rejected attempts and raw replies are not stored. | Marks, confidence, rationale and criteria after checking. Raw replies are not stored. |
| **Integrity** | — | SHA-256 of the answer that was assessed. A suggestion for an older version of the answer is not shown. |
| **People** | Who requested it and, in the audit log, who added it | Who requested it and who decided |
| **Human edits** | The generated original stays in the draft. Later edits are logged with the editor, type and marks, but **not** the wording before and after. | Every saved mark is kept with the examiner, previous marks, comment and time |
| **Decision** | Draft: *applied* or *discarded*. Paper: submitted, approved or returned, with person, time and comment. | *Accepted*, *changed* or *dismissed*, with person and time |

The setup proposal (the first generation step) leaves no lasting record: its result is held for one hour. Only the setup the author confirms is stored.

**Audit events:** `ai.paper_requested`, `paper.ai_generated`, `ai.marks_requested`, `settings.ai_provider_updated` and `settings.ai_provider_test`, besides the existing `paper.*`, `question.*` and `result.*` events. Entries hold the user, time, IP address and browser. API keys and answer keys are never written to them. Discarding a draft and generating missing questions are not audit events.

**Retention as implemented**

| Record | Kept |
|---|---|
| Drafts, suggestions, examiner marks and audit entries (database) | No automatic deletion. Suggestions are removed if the answer they belong to is deleted. |
| Audit log file (a copy of the main audit details) | 90 days |
| Setup proposals | 1 hour |
| Failed background jobs | 7 days |

The institution has not yet set a retention period for AI records. It should be at least six months, cover the whole appeal period, and end with deletion once the records are no longer needed. **Gap**

## 6. Data privacy and security

**Data sent to the provider**

| Feature | Sent | Not added |
|---|---|---|
| Generation | Author's instructions, paper title, internal description, section details, and short excerpts of existing questions to avoid repeats | Any candidate data |
| Suggested marks | Question, maximum marks, answer key, and the text of the answer | Name, username, registration number, examination, earlier results, pictures and attachments |

Two limits apply. Candidates can write personal details in an answer, and these are sent unfiltered. Authors can type personal or confidential information into the instructions; the page tells them not to.

**Technical measures**

- **Server-side only.** Calls to providers are made by the server. The browser never contacts a provider.
- **API keys** are encrypted with the application key, hidden from serialised data, never sent back to the browser and redacted in the audit log. A stored key is removed if the provider's host changes, so it cannot be sent to another address.
- **Transport.** Providers that need a key must use HTTPS. Redirects are not followed. Ollama may use plain HTTP, so run it on the same server or a trusted network.
- **Access** uses the existing permissions: `papers.manage` for generation, `evaluation.perform` for suggestions, `settings.manage` for providers. Authors see only their own drafts (super administrators see all). Requests are rate-limited.

**Choice of provider**

- **Self-hosted:** with Ollama on the institution's own hardware and a local model, the data stays on its network. Ollama models whose name ends in "cloud" do not run locally.
- **Hosted:** OpenAI, Anthropic, Google Gemini and Grok are supported. Data then leaves the institution. Before use, settle the data processing agreement, place of processing, provider retention, use for training, and international transfers.

Candidates' answers are personal data even without a name. Where the GDPR applies, establish the legal basis, privacy notice and any data protection impact assessment first.

## 7. Limitations, bias and appeals

| Limitation | What the system does | What people must do |
|---|---|---|
| **Wrong facts or keys (hallucination)** | Checks structure: question type, number of options, number of correct options, that a key exists, and that the question text does not give the options or the answer away. Marks always come from the confirmed setup. It **cannot** check that a question is factually correct. | Check every question and key |
| **Misread instructions** | Reads common statements of counts, marks and time directly, and lists what is missing or does not match | Check the setup before generating |
| **Repeated questions** | Rejects questions with the same text as one in the draft or target paper. Reworded duplicates can pass. | Look for similar questions |
| **Vague answer keys** | Refuses to suggest marks without an answer key. The model is told to lower its confidence if the key is vague. | Write specific marking schemes |
| **Unsupported marks** | Checks that quoted evidence really occurs in the answer. Otherwise it shows a warning and limits confidence to 30%. | Mark flagged answers unaided |
| **Candidates addressing the AI** | Treats the answer as data, separates it from the rules, and applies the evidence check. This reduces the risk but does not remove it. | Read the answer, not only the suggestion |
| **Bias** (language, dialect, style, unusual but correct answers) | The model is told not to reward length or style, not to penalise spelling unless the key asks for it, and to accept other wording. Names are not added. **No bias or accuracy testing has been done.** | Sample and compare marks across groups before and during use |
| **Confidence** | Shown as reported by the model, with the limit above. It is **not** calibrated. | Do not use it to decide which answers to skip |
| **Pictures and attachments** | Warns that the AI could not see them | Mark that part unaided |

### Review and appeal of marks

The software has **no appeal form, deadline or case tracking**. **Gap** The institution must run appeals under its own regulations. The system supports these steps:

1. The candidate sees the published result and, if the examination allows answer review and has closed for everyone, the answer sheet with any examiner comments.
2. The candidate appeals through the institution's own channel.
3. Staff withhold the published result and re-open it. Re-opening clears the earlier verification and approval.
4. An examiner other than the first one marks the answer again **without asking for an AI suggestion**. The old and new marks, both examiners and any comment are kept.
5. The result is verified, approved and published again. Each step is in the audit log.
6. The institution replies and, where AI was used, explains its role using the stored suggestion and the examiner's decision.

The software does not enforce the two conditions in step 4, and the earlier suggestion may still be mentioned on the marking page.

## 8. Open actions

These are proposed priorities. Owners and dates must be set by the institution.

| # | Action | Type | Proposed priority |
|---|---|---|---|
| 1 | Tell examinees about AI-drafted questions and AI-assisted marking | Software and policy | Before AI marking is used for real grades |
| 2 | Publish an appeal and explanation procedure that names a second examiner | Policy, later software | Before AI marking is used for real grades |
| 3 | Test suggested marks against experienced examiners, including for bias, with each model used | Validation | Before AI marking is used for real grades |
| 4 | Train authors and examiners and keep records | Organisation | Before access is given |
| 5 | Require the *After verification* policy and separate people for marking and approval | Policy, later software | Before AI marking is used for real grades |
| 6 | Show the AI origin, provider and model on questions to paper reviewers | Software | High |
| 7 | Store the exact prompt and raw reply of each call, and the wording of question edits | Software | High |
| 8 | Set a retention period and delete AI records automatically afterwards | Policy and software | High |
| 9 | Obtain a legal opinion on scope, provider or deployer role, Articles 50(2) and 86, and data protection | Legal | High |
| 10 | Prepare the remaining high-risk obligations for marking and camera monitoring | Legal and organisation | Before 2 December 2027 |

Review this document when a provider, model, AI feature or relevant law changes, and at least once a year.

## Sources

**Law** (checked 19 December 2026). The article texts were read in the European Commission's consolidated version as at 27 July 2026. The Official Journal text could not be opened during this check and takes precedence.

- [Article 2, scope](https://ai-act-service-desk.ec.europa.eu/en/ai-act/article-2)
- [Article 4, AI literacy](https://ai-act-service-desk.ec.europa.eu/en/ai-act/article-4)
- [Article 5, prohibited practices](https://ai-act-service-desk.ec.europa.eu/en/ai-act/article-5)
- [Article 6, classification](https://ai-act-service-desk.ec.europa.eu/en/ai-act/article-6) and [Annex III](https://ai-act-service-desk.ec.europa.eu/en/ai-act/annex-3)
- [Article 26, deployers](https://ai-act-service-desk.ec.europa.eu/en/ai-act/article-26)
- [Article 50, transparency](https://ai-act-service-desk.ec.europa.eu/en/ai-act/article-50)
- [Article 86, right to explanation](https://ai-act-service-desk.ec.europa.eu/en/ai-act/article-86)
- [Article 113, dates of application](https://ai-act-service-desk.ec.europa.eu/en/ai-act/article-113)
- [Digital Omnibus on AI](https://artificialintelligenceact.eu/ai-act-explorer/digital-omnibus/) (secondary source, also for the Article 50(2) transition period)

**Implementation**

| Subject | Code |
|---|---|
| Setup proposal, generation, adding to a paper | `app/Services/Ai/PaperPlanner.php`, `QuestionGenerator.php`, `PaperDraftService.php` |
| Suggested marks | `app/Services/Ai/MarkingAssistant.php`, `app/Models/AiMarkSuggestion.php` |
| Marks and result workflow | `app/Services/Exam/ResultService.php`, `app/Http/Controllers/EvaluationController.php` |
| Providers and keys | `app/Models/AiProvider.php`, `app/Services/Ai/Drivers/`, `app/Http/Controllers/Admin/AiProviderController.php` |
| Records | `database/migrations/2026_12_19_000100_create_ai_tables.php`, `app/Services/AuditLogger.php` |
| Camera monitoring | [architecture.md](architecture.md#on-device-vision) |
| Tests | `tests/Feature/PaperGenerationTest.php`, `AiMarkingTest.php`, `AiProviderSettingsTest.php` |
