# Database design

MariaDB 10.6+ or MySQL 8 with the InnoDB engine and `utf8mb4`. All times are stored in UTC and shown in the display time zone (`APP_DISPLAY_TIMEZONE`, which can be changed in Settings). The migrations in `database/migrations` are the source of truth.

## Overview

```
users ─┬─ student_profiles (1:1, students only)
       ├─ student_enrollments ── courses, academic_sessions, student_groups
       └─ model_has_roles (spatie/laravel-permission)

papers ─┬─ paper_sections
        └─ questions ── question_options

exams ── papers, courses, academic_sessions
  ├─ exam_venues ── exam_centers ── exam_rooms, exam_center_staff
  ├─ exam_staff (invigilators and others, optionally per centre or room)
  ├─ exam_registrations ── users, student_enrollments, exam_centers, exam_rooms
  └─ exam_attempts ── attempt_questions ── answer_evaluations
                   └─ attempt_activity_events, exam_incidents
```

## Areas

| Area | Tables | Notes |
|---|---|---|
| People | `users`, `student_profiles` | `users` holds sign-in data for everyone. Student details (registration number, date of birth, guardian, national ID) live in `student_profiles`. Identity photos are private files referenced by `users.avatar_path`. |
| Academic | `courses`, `academic_sessions`, `student_groups`, `student_enrollments` | An enrollment is one student in one course in one session (unique together). Its status (`active`, `completed`, `suspended`, `withdrawn`, `transferred`) and dates make up the student's history. Enrollments are never hard-deleted while registrations point at them. |
| Centres | `exam_centers`, `exam_rooms`, `exam_center_staff` | Rooms have a capacity and a number of computer seats, used for seat allocation |
| Papers | `papers`, `paper_sections`, `questions`, `question_options` | Every question belongs to exactly one paper. There is no shared question bank; a question is re-used only by copying it explicitly. |
| Examinations | `exams`, `exam_venues`, `exam_staff`, `exam_registrations` | An examination uses one approved paper version and can take place at several centres (`exam_venues`) |
| Delivery and results | `exam_attempts`, `attempt_questions`, `answer_evaluations`, `attempt_activity_events`, `exam_incidents` | `attempt_questions` freezes the questions and option order a candidate received. Results live on `exam_attempts`. |
| System | `settings`, `audit_logs`, `announcements`, `data_transfers`, `sessions`, `cache`, `jobs` | Secret settings are encrypted at rest |

## Integrity rules

- **Paper versions.** `papers (code, version)` is unique. Only a paper whose status is `draft` and that has never been delivered to a candidate can be edited (`Paper::isEditable`). A new version copies the paper and its questions to a new row with `version + 1` and `parent_id` pointing at the original. An examination always points to the exact version it used.
- **Paper workflow.** `draft → under_review → approved → archived`. A reviewer can return a paper to draft with a comment. Submitting runs the checks in `PaperValidator`: every question has a body, MCQs have enough distinct options and a correct answer, subjective questions have an answer key, and the marks add up.
- **Delivered data is protected.** Papers used by an examination cannot be deleted (`restrictOnDelete`), and neither can students with registrations or attempts.
- **Results are private until published.** Students see a result only when `exam_attempts.result_status = 'published'` (`ResultService::visibleToStudent`). The public `/verify` page finds published results only.
- **Unique seats.** A seat number is unique within a room for one examination. This is checked when seats are assigned.

## Indexes

Indexes follow the main queries: papers by status and date; questions and options by parent and order; enrollments by course, session and status; examinations by status and start; registrations by examination and status; attempts by examination, user and status.

## Resetting a development database

```bash
php artisan migrate:fresh --seed
php artisan db:seed --class=DemoDataSeeder
```

`migrate:fresh` deletes every table, so never run it on a database that holds real data. The demo seeder refuses to run when `APP_ENV=production`.
