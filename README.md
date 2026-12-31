# 2en Apps Management System

## About The Project

The 2en Apps Management System is a web-based system designed to manage HR activities and simplify daily employee management processes.

## Technologies Used

- **Frontend:** Vue.js
- **Backend:** Laravel
- **Database:** MySQL
- **API:** REST API

## System Modules

1. Dashboard, staff profile and details
2. Attendance Management
3. Leave Management
4. Claims Management
5. Payslip Records (HR upload/review; employees see their own payslips under Staff Profile → Statutory & Payroll)

## Payslip setup

Run `php artisan migrate` then `php artisan db:seed --class=PayslipSeeder` in `backend/` to create the `payslips` table and three months of demo payslips. Uploaded files are stored privately in `backend/storage/app/private/payslips`; do not expose that directory publicly. Every upload, download and deletion is written to `audit_logs`.

## Project Structure

```text
2en-Apps-Management-System/
├── frontend/
├── backend/
├── docs/
└── README.md
```

## Development Team

- Ziyad
- Rafiq
- Shafiqah
- Nadhirah

## Project Status

Currently in development.
