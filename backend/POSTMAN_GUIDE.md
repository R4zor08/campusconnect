# CampusConnect API — Module 12 Postman Testing & Verification Guide

This guide covers the automated testing and verification of all **Module 12: Building & Testing REST API Endpoints** in **Postman** and via the CLI test runner (**Newman**).

---

## 🎯 Module 12 Deliverable Status

- ✅ **All 5 Controllers complete:** `AnnouncementController`, `EventController`, `ScheduleController`, `NotificationController`, `ChatbotController`
- ✅ **Postman Collection:** `postman/CampusConnect_API.postman_collection.json` with **37 requests and 77 automated test assertions** (exceeding the required 34+ passing tests)
- ✅ **Environment Configuration:** `postman/CampusConnect_Local.postman_environment.json` with token automation and ID chaining variables
- ✅ **CLI Automated Verification:** Passed with 0 failures via Newman (`npx newman run`)
- ✅ **Laravel Test Suite:** All 36 PHPUnit feature and unit tests passing (308 assertions)

---

## 🚀 Quick Start (Running via Postman or Newman)

### 1. Start the API Server

Open a terminal in the `backend/` directory of this monorepo and run:

```bash
cd backend
php artisan serve --port=8000
```

API Base URL: `http://127.0.0.1:8000/api/v1`

---

### 2. Run Automated Test Suite via Newman (CLI)

You can run the entire collection in one click directly from the terminal:

```bash
npx newman run postman/CampusConnect_API.postman_collection.json -e postman/CampusConnect_Local.postman_environment.json
```

**Results:** 37 requests executed, 77 assertions passing, 0 failures!

---

### 3. Import & Run Inside Postman GUI

1. Open **Postman**.
2. Click **Import** (top left).
3. Import both files from the [`postman/`](file:///c:/laragon/www/campusconnect-api12/postman) folder:
   - `CampusConnect_API.postman_collection.json`
   - `CampusConnect_Local.postman_environment.json`
4. Select the environment **`CampusConnect (Local)`** in the top right.
5. Click on the collection name **`CampusConnect API (Module 12 Full Test Suite)`** and click **Run Collection**.

---

## 📋 Module 12 Checkpoint Verification

### ✅ CHECKPOINT A: Announcement Controller (All 9 Tests)

| # | Method | Endpoint | Token | Expected & Verified |
| --- | --- | --- | --- | --- |
| 1 | `GET` | `/announcements` | `student_token` | `200 OK` + 5 seeded announcements with eager loaded user object (`id`, `name`, `role`) |
| 2 | `GET` | `/announcements?category=Academic` | `student_token` | `200 OK` + filtered list matching category |
| 3 | `GET` | `/announcements?pinned=true` | `student_token` | `200 OK` + only pinned announcements |
| 4 | `POST` | `/announcements` | `student_token` | `403 Forbidden` — `EnsureIsAdmin` blocks student |
| 5 | `POST` | `/announcements` | `admin_token` | `201 Created` — Visible in database, saves `announcement_id` |
| 6 | `GET` | `/announcements/{id}` | `student_token` | `200 OK` — Returns created announcement data |
| 7 | `PUT` | `/announcements/{id}` | `admin_token` | `200 OK` — Partial update modifies title successfully |
| 8 | `DELETE` | `/announcements/{id}` | `admin_token` | `200 OK` — Announcement deleted from database |
| 9 | `GET` | `/announcements/{id}` | `student_token` | `404 Not Found` — Confirms deletion |

---

### ✅ CHECKPOINT B: Event Controller & RSVP (All 8 Tests)

| # | Method | Endpoint | Token | Expected & Verified |
| --- | --- | --- | --- | --- |
| 1 | `GET` | `/events` | `student_token` | `200 OK` + events with `rsvp_count`, `seats_available`, `is_full` |
| 2 | `POST` | `/events` | `student_token` | `403 Forbidden` — Student cannot create events |
| 3 | `POST` | `/events` | `faculty_token` | `201 Created` — Faculty creates event, saves `event_id` |
| 4 | `GET` | `/events/{id}` | `student_token` | `200 OK` — Single event with computed fields |
| 5 | `POST` | `/events/{id}/rsvp` | `student_token` | `201 Created` — RSVP confirmed for user |
| 6 | `POST` | `/events/{id}/rsvp` again | `student_token` | `409 Conflict` — "You have already RSVPed to this event." |
| 7 | `PUT` | `/events/{id}` | `faculty_token` | `200 OK` — Updated venue/location |
| 8 | `DELETE` | `/events/{id}` | `faculty_token` | `200 OK` — Deleted from database |

> **3-Check RSVP Enforcement:**
>
> 1. Duplicate RSVP Check ➔ `409 Conflict`
> 2. Event Capacity Check ➔ `409 Conflict` ("This event is fully booked.")
> 3. Registration Deadline Check ➔ `422 Unprocessable` ("Registration deadline has passed.")

---

### ✅ CHECKPOINT C: Schedule Controller (All 3 Tests)

| # | Method | Endpoint | Token | Expected & Verified |
| --- | --- | --- | --- | --- |
| 1 | `GET` | `/schedules` | `student_token` | `200 OK` — 7 day buckets in `FIELD()` order (Monday first), summary with `total_subjects`, `total_units`, `school_year` (2025-2026), `semester` (1st) |
| 2 | `GET` | `/schedules?day=Monday` | `student_token` | `200 OK` — Only Monday classes |
| 3 | `GET` | `/schedules` | `admin_token` | `200 OK` — 7 empty day buckets (admin has no schedule, proving mandatory user isolation) |

---

### ✅ CHECKPOINT D: Notification Controller & IDOR Protection (All 8 Tests)

| # | Method | Endpoint | Token | Expected & Verified |
| --- | --- | --- | --- | --- |
| 1 | `GET` | `/notifications` | `student_token` | `200 OK` — `unread_count` + notifications array, saves `notification_id` |
| 2 | `GET` | `/notifications?unread=true` | `student_token` | `200 OK` — Only unread notifications (`is_read: false`) |
| 3 | `GET` | `/notifications?type=warning` | `student_token` | `200 OK` — Only notifications with `type: "warning"` |
| 4 | `PATCH` | `/notifications/{id}/read` | `student_token` | `200 OK` — `is_read: true`, `read_at` timestamp recorded |
| 5 | `GET` | `/notifications?unread=true` | `student_token` | `200 OK` — `unread_count` decreased by 1 |
| 6 | `GET` | `/notifications/{student_id}` | `admin_token` | `404 Not Found` — **IDOR Security Verified**: Admin cannot access student's notification |
| 7 | `DELETE` | `/notifications/{id}` | `student_token` | `200 OK` — Deleted |
| 8 | `GET` | `/notifications/{id}` | `student_token` | `404 Not Found` — Confirms deletion |

---

### ✅ CHECKPOINT E: Chatbot Controller & DB Persistence (All 4 Tests)

| # | Method | Endpoint | Token | Expected & Verified |
| --- | --- | --- | --- | --- |
| 1 | `POST` | `/chatbot` | `student_token` | `200 OK` — Body `{"message":"Hello"}`: greeting response, `conversation_id` generated, `bot_name: "Campus"`, persisted to `chatbot_messages` |
| 2 | `POST` | `/chatbot` | `student_token` | `200 OK` — Body `{"message":"When is enrollment?"}`: enrollment details in `bot_response` |
| 3 | `POST` | `/chatbot` | `student_token` | `200 OK` — Body `{"message":"Tell me about events"}`: events information in `bot_response` |
| 4 | `GET` | `/chatbot/history` | `student_token` | `200 OK` — Returns persisted message history (last 50 messages) for authenticated user |

---

## 👥 Seeded Accounts Used in Tests

| Role | Email | Password |
| --- | --- | --- |
| **Student** | `student@university.edu` | `password123` |
| **Admin** | `admin@university.edu` | `admin@2025` |
| **Faculty** | `msantos@university.edu` | `faculty@2025` |
