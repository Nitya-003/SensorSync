<p align="center">
  <img src="frontend/SensorSync%20Portal.png" alt="SensorSync Portal, CSIR-NPL" width="100%">
</p>

# SensorSync

SensorSync is a web portal for monitoring IoT environmental sensors and managing their data. It brings together live readings, history, analysis, sensor metadata, calibration records and semantic (RDF) exports.

## Features

- **Dashboard and real-time view** of temperature and humidity readings
- **History reports, analysis and sensor comparison** with charts
- **Sensor map and information** pages for deployed devices and their metadata
- **Calibration management**, including measurement uncertainty and DCCS export
- **Data validation** through file hashing and secure downloads
- **User management** with login, roles and OTP-based flows
- **RDF (Turtle) export** using semantic web vocabularies such as SSN/SOSA and QUDT

## Calibration module

The calibration module was prepared by **Nitya Gosain** as part of a Full Stack Web Developer internship at **CSIR–National Physical Laboratory (CSIR-NPL)**, July–September 2026.

It lets users:

- add, edit, delete and view calibration records, for all sensors or one sensor
- record the date, location, coordinates, reference standard and method
- record standard uncertainty, coverage factor, expanded uncertainty and distribution
- track status: `Pending`, `Calibrated`, `Failed` or `Expired`
- generate an RDF record when a calibration is added
- export a record in a DCCS (Digital Calibration Certificate) representation as JSON

| Part | File |
| --- | --- |
| User interface | `frontend/src/pages/admin/Calibration.jsx` |
| API | `backend/ctrl2/beans/Calibration.php` |
| RDF and DCCS generation | `backend/ctrl1/beans/rdf.php` |

### Calibration API

Base path: `/lostdevs/backend/ctrl2/beans/Calibration.php`

| Method | Request | Purpose |
| --- | --- | --- |
| GET | `?list_sensors=1` | List sensors |
| GET | (no parameters) | List all calibration records |
| GET | `?sensor_id=<id>` | Records for one sensor |
| GET | `?format=dccs&calibration_id=<id>` | DCCS export |
| POST | `{"type":"add", ...}` | Add a record (`sensor_id` and `performance_date` required) |
| POST | `{"type":"edit","calibration_id":"...", ...}` | Update a record (send all fields; omitted ones are cleared) |
| POST | `{"type":"delete","calibration_id":"..."}` | Delete a record |

## Tech stack

- **Frontend:** React 19, Vite 6, Material UI, Recharts, Leaflet, React Router
- **Backend:** PHP, EasyRdf, PHPMailer
- **Database:** SQLite, created and seeded automatically by `backend/db_config.php`

## Getting started

### Requirements

- Node.js 20 or later
- PHP 8 with the `pdo_sqlite`, `curl`, `mbstring` and `openssl` extensions

### 1. Start the backend

```bash
cd backend
php -S 127.0.0.1:8000 router.php
```

### 2. Start the frontend

```bash
cd frontend
npm install
npm run dev
```

Open `http://localhost:5173/csir/sensorsync/dist/`. Vite forwards `/lostdevs` requests to the backend. To use a different backend address, set `VITE_BACKEND_URL`.

### 3. Sign in (local demo only)

| Role | Email | Password |
| --- | --- | --- |
| Admin | `admin@nplindia.res.in` | `Admin@123` |
| User | `user@gmail.com` | `User@123` |

Change or remove these accounts before deploying.

### File hashing and secure download (optional)

These features need [Composer](https://getcomposer.org/) packages:

```bash
cd backend/ctrl2/hashing
composer install
```

### Email (optional)

For OTP and password reset emails, copy `backend/ctrl2/mail_config.example.php` to `mail_config.php` in the same folder and fill in your SMTP details.

## Project structure

```
SensorSync/
├── frontend/                        React application
│   └── src/{pages,components,contexts}
├── backend/
│   ├── router.php                   Development server router
│   ├── db_config.php                SQLite setup and seed data
│   ├── ctrl1/                       Sensor data ingestion and RDF generation
│   ├── ctrl2/                       Portal APIs, authentication, hashing
│   ├── sensor_logger_backend_nitya/
│   └── sensor_logger_backend_keshav/
└── LICENSE
```

## License

Licensed under the [Apache License 2.0](LICENSE).
