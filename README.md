# Harmony Music Lessons: CSR Demo (IS202)

A small customer-service web app for a music-lesson business, written in plain PHP 8 and MySQL and run locally with XAMPP. There's no framework, Composer or build step.

- **Staff** schedule lessons, run instructor payroll and manage teaching materials.
- **Instructors** see their own lessons (read-only) and upload or download materials.
- **Customers** see their balance, upcoming lessons and payment history, and can make a fake payment.

> Demo only: no real payments are processed and no card details are collected or stored.

---

## 1. Install XAMPP

Download XAMPP with **PHP 8.x** from <https://www.apachefriends.org> and install it.

| | Windows | Mac |
|---|---|---|
| Install location | `C:\xampp` | `/Applications/XAMPP` (use the regular installer, not the "VM" version) |
| Control panel | **XAMPP Control Panel** from the Start menu | **XAMPP** app (manager-osx) → *Manage Servers* tab |
| Web folder (`htdocs`) | `C:\xampp\htdocs` | `/Applications/XAMPP/xamppfiles/htdocs` |

## 2. Copy the project into htdocs

Copy this whole folder into `htdocs` and rename it **`music-csr`** (a name without spaces gives a cleaner URL):

- Windows: `C:\xampp\htdocs\music-csr\`
- Mac: `/Applications/XAMPP/xamppfiles/htdocs/music-csr/`

You should end up with `htdocs/music-csr/login.php`, `htdocs/music-csr/includes/db.php`, and so on.

**Mac only:** Apache needs permission to save uploaded files. Open Terminal and run:

```bash
chmod -R 777 /Applications/XAMPP/xamppfiles/htdocs/music-csr/uploads
```

(Windows needs no extra step.)

## 3. Start Apache and MySQL

In the XAMPP control panel, click **Start** next to **Apache** and **MySQL**. Both should turn green or show "Running".

## 4. Import the database in phpMyAdmin

1. Open <http://localhost/phpmyadmin>.
2. Click the **Import** tab at the top. Do this from the home screen, with no database selected in the left sidebar.
3. **Choose file** → select **`schema.sql`** → scroll down → click **Import** (or **Go**).
   This creates the `music_csr` database and all its tables.
4. Click **Import** again → select **`seed.sql`** → **Import**.
   This loads the demo instruments, instructors, customers, lessons, payments, materials and logins.

The order matters: always import `schema.sql` first, then `seed.sql`.

> **Reset the demo at any time:** import `schema.sql` then `seed.sql` again. `schema.sql` drops and recreates the database. Lesson dates in `seed.sql` are relative to the day you import (for example "yesterday" or "in 7 days"), so the demo always has both past and upcoming lessons.

## 5. Open the app

**<http://localhost/music-csr/>**

## 6. Demo logins

Every account uses the password **`password123`**.

| Role | Username | Lands on | Notes |
|---|---|---|---|
| Staff | `staff` | Schedule | Full access: schedule, payroll, materials |
| Instructor | `maria` | Materials | Teaches **Piano and Violin**, $45/h |
| Instructor | `james` | Materials | Teaches **Guitar and Drums**, $40/h |
| Instructor | `aiko` | Materials | Teaches **Piano**, $50/h |
| Customer | `emma` | My account | Starts with $60.00 due |
| Customer | `liam` | My account | Starts at $0.00 (paid up) |
| Customer | `olivia` | My account | Starts with $20.00 due |
| Customer | `noah` | My account | Starts with $60.00 due |
| Customer | `ava` | My account | Starts with a $20.00 credit |

`seed.sql` already contains valid bcrypt hashes. If logins ever stop working, open <http://localhost/music-csr/setup.php> and click **Reset demo passwords**. That sets every account back to `password123`, and it only works from your own computer.

---

## Files

| File | What it does |
|---|---|
| `schema.sql` | Creates the `music_csr` database: 8 InnoDB tables with foreign keys |
| `seed.sql` | Demo data, including logins with real bcrypt hashes |
| `setup.php` | Optional: resets every demo password to `password123` (localhost only) |
| `includes/db.php` | Shared PDO connection, database settings and timezone |
| `includes/auth.php` | Sessions, `requireRole()`, the `e()` escape helper, CSRF tokens, formatting |
| `includes/header.php` / `footer.php` | Page layout and a role-based nav bar |
| `index.php` | Sends you to your home page, or to login |
| `login.php` / `logout.php` | Log in with `password_verify()`, redirect by role; log out |
| `schedule.php` | Lesson list, filters, new/edit form, overlap check, complete/cancel (staff); read-only list (instructors) |
| `payroll.php` | Instructor pay for a date range: one `GROUP BY` query plus a grand total |
| `materials.php` | Upload form (type and size checks, random file names) and a filterable library |
| `download.php` | Sends a material file to a logged-in staff member or instructor |
| `portal.php` | Customer balance, upcoming lessons, payment history, fake "Pay now" |
| `style.css` | The single stylesheet |
| `uploads/` | Uploaded files, plus 4 sample files used by the seed data |
| `uploads/.htaccess` | Stops PHP from running in this folder and blocks direct access |
| `includes/.htaccess` | Blocks direct browser access to the shared code |

## Key ideas (for the presentation)

1. **Junction table (many-to-many).** `instructor_instrument` holds one row per (instructor, instrument) pair, with a composite primary key, so a teacher can teach several instruments. The schedule form embeds these pairs as JSON, and JavaScript filters the instructor dropdown to teachers of the chosen instrument. The server re-checks the pair, and a composite foreign key on `lesson(instructor_id, instrument_id)` means MySQL itself refuses an invalid pair.
2. **Calculated balance, never stored.** `balance = SUM(price of completed lessons) − SUM(payments)` is computed on every page load in `portal.php`, so it can never drift out of sync with the lessons and payments.
3. **Calculated instructor pay.** `payroll.php` uses one `GROUP BY` query: completed lessons in the date range, total minutes ÷ 60 × hourly rate.
4. **Prepared statements everywhere.** Every query uses `?` or `:name` placeholders, with values passed separately to `execute()`, which prevents SQL injection.
5. **Output escaping.** Every value printed into HTML goes through `e()` (`htmlspecialchars`), which prevents XSS.
6. **Password hashing.** Only `password_hash()` bcrypt hashes are stored, and they are checked with `password_verify()`.
7. **Double-booking check.** Two time ranges overlap when `existing.start < new.end AND existing.end > new.start`. The check runs inside a transaction that locks the instructor's row.
8. **Safe uploads.** Allowed extensions plus a content-type check, a 10 MB limit, random file names, only the path stored in MySQL, and an `.htaccess` that stops scripts in `uploads/` from running.

---

## Troubleshooting

| Problem | Fix |
|---|---|
| "Database connection failed" | Start MySQL in XAMPP and import `schema.sql` then `seed.sql`. If you set a MySQL root password, put it in `DB_PASS` in `includes/db.php`. |
| Apache won't start (port 80 in use) | Another program (Skype, IIS, another web server) is using port 80. Close it, or change Apache's port in XAMPP's config and use `http://localhost:8080/music-csr/`. |
| Lesson times look a few hours off | Set `APP_TIMEZONE` in `includes/db.php` to your timezone, e.g. `America/Chicago`. |
| Upload says "Could not save the file" (Mac) | Run the `chmod` command from step 2. |
| Upload over XAMPP's 40 MB limit shows PHP warnings | PHP drops any request bigger than `post_max_size` in `php.ini` (40 MB in XAMPP) before the app runs. Files from 10 MB up to that limit get the app's normal "too large" message. |
| Login fails for a demo user | Open `setup.php` and click **Reset demo passwords**. |

## Deploying to Render (Docker Hub + GitHub Actions)

Every push to `main` runs `.github/workflows/deploy.yml`, which builds the
Docker image, pushes it to Docker Hub (tagged `latest` and the commit SHA),
then calls a Render deploy hook so Render pulls that exact image.

The image runs its own MariaDB server when no `DB_HOST` is set, loading
`schema.sql` and `seed.sql` on startup. No external database is needed. The
data is temporary: every restart or redeploy resets to the demo data and the
sample files. (Docker Compose still uses its separate `db` service.)

**1. Docker Hub.** Create a repository named `music-csr` (to use another name,
add a GitHub Actions *variable* `DOCKERHUB_REPO`). Create an access token under
Account settings → Personal access tokens (Read & Write).

**2. GitHub secrets.** In the repo, Settings → Secrets and variables → Actions,
add `DOCKERHUB_USERNAME` and `DOCKERHUB_TOKEN`. Run the workflow from the
Actions tab (or push) so the first image is published.

**3. Render service.** New → Web Service → *Existing image* →
`docker.io/<your-dockerhub-username>/music-csr:latest` (add registry
credentials if the Docker Hub repo is private). No environment variables are
required; leave `PORT` unset since Render provides it.

**4. Deploy hook.** In the Render service, Settings → Deploy Hook, copy the URL
and save it as the GitHub secret `RENDER_DEPLOY_HOOK_URL`. From then on every
push to `main` deploys automatically.
