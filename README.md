# FK Student Club & Event Management System

A web platform for the Faculty of Computing (FK), UMPSA, that automates student club administration, event registration and attendance tracking.

Built as the final project for **BCS2243 Web Engineering** (group SC2A3), 2026.

## Features
- **Role-based login**: separate dashboards for admins, club committees and students
- **Club management**: create, edit and delete clubs and committee members
- **Events**: create events, open registration and track who signed up
- **QR-code check-in**: time-slot QR codes for event attendance (using [PHP QR Code](http://phpqrcode.sourceforge.net/))
- **Merit points**: automatic merit allocation based on attendance
- **Analytics report** for admins

## Tech stack
PHP · MySQL · HTML · CSS · JavaScript

## Run it locally (XAMPP)
1. Copy this folder into `xampp/htdocs/`.
2. In phpMyAdmin, create a database called `fk_clubevent` and import `database/schema.sql`.
3. Copy `config.example.php` to `config.php` and fill in your database details.
4. Open `http://localhost/fk-student-club/` in your browser and register an account.

## Notes
- The database export contains the table structure only. Real user data from the hosted version is not included.
- `uploads/` and `QR_Codes/` are filled in automatically while the app runs.
