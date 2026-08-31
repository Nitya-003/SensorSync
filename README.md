# IoT Sensor Data Management System - Authentication and Calibration Enhancements

## Overview

This repository contains enhancements made to an existing IoT Sensor Data Management System during an internship at CSIR-NPL.

The work focused on analysing the existing system, identifying functional gaps, and implementing improvements in two major areas:

- Authentication and user management
- Calibration data management

The existing system already supported sensor data storage and RDF generation. The work in this repository focuses on resolving issues identified in the authentication workflow and developing support for managing sensor-specific calibration information.

---

## Identified Gaps

### 1. Authentication Gap

The existing system contained a login interface and a `users` table; however, new user registration was not functioning correctly. User data was not being inserted into the PostgreSQL database, and registration resulted in server errors due to issues related to the existing backend configuration.

The Forgot Password functionality also required improvement, particularly for generating reset tokens and integrating an email-based password reset workflow.

### 2. Calibration Data Gap

The existing system did not provide a dedicated interface for managing calibration information associated with individual sensors.

Calibration information is important for maintaining details related to sensor performance, calibration history, uncertainty, reference standards, and calibration status. Therefore, a structured approach was required to support sensor-specific calibration data.

---

## Implemented Enhancements

### Authentication Module

The authentication workflow was improved by implementing and fixing the following functionality:

- User registration with PostgreSQL database integration
- Duplicate email validation
- Secure password hashing using BCRYPT
- User login functionality
- Session management
- Login attempt tracking
- Forgot Password functionality
- Secure password reset token generation
- Password reset workflow
- PHPMailer integration for email-based password reset
- Frontend profile-related issue fixes
- CORS handling for frontend-backend communication

The authentication backend communicates directly with PostgreSQL instead of relying on the previous configuration that caused registration issues.

### Authentication Workflow

```text
User Registration
       │
       ▼
Validate User Details
       │
       ▼
Check Existing Email
       │
       ├── Email Exists → Registration Rejected
       │
       ▼
Hash Password
       │
       ▼
Store User in PostgreSQL
       │
       ▼
Create User Session
```

### Password Reset Workflow
```text
Forgot Password Request
       │
       ▼
Check User Email
       │
       ▼
Generate Secure Reset Token
       │
       ▼
Store Token and Expiry
       │
       ▼
Generate Reset Link
       │
       ▼
PHPMailer Integration
       │
       ▼
Password Reset
       │
       ▼
Registration Successful
```

> **Note:** PHPMailer integration and the password reset workflow have been implemented. SMTP credentials and email account configuration are required for actual email delivery.

### Calibration Module
A calibration management structure was developed to support the management of calibration information associated with individual sensors. The module is designed to allow calibration details to be entered and managed in a structured manner.
The calibration information includes fields such as:
- Calibration ID
- Sensor ID
- Sensor Type
- Calibration Date
- Performance Location
- Reference Standard
- Calibration Method
- Measurement Uncertainty
- Coverage Factor
- Distribution
- Calibration Status
The calibration module establishes a sensor-specific relationship so that calibration information can be associated with the corresponding sensor.

---

## Technologies and Standards Used

<p align="left">
  <img src="https://skillicons.dev/icons?i=php,postgres,js,html,css" />
</p>

<p>
  <img src="https://img.shields.io/badge/REST%20API-API%20Integration-blue?style=for-the-badge" />
  <img src="https://img.shields.io/badge/PHPMailer-Email%20Integration-777BB4?style=for-the-badge&logo=php&logoColor=white" />
  <img src="https://img.shields.io/badge/DCCS-Digital%20Calibration%20Data-orange?style=for-the-badge" />
  <img src="https://img.shields.io/badge/RDF-Semantic%20Data-success?style=for-the-badge" />
</p>

---

## Future Work

The system can be further extended with additional semantic and functional enhancements:

- Complete the integration of calibration records with the RDF/TTL generation pipeline using DCCS concepts.
- Introduce **PROV-O (Provenance Ontology)** to capture information about how sensor observations and datasets are generated and processed.
- Integrate **OWL-Time** concepts for standardized semantic representation of observation and calibration timestamps.
- Use **QUDT** for standardized representation of physical quantities, numerical values, and measurement units.
- Add **GeoSPARQL concepts** for representing sensor and calibration location information.
- Introduce a semantic reasoning layer using ontology rules to infer additional information from sensor and calibration data.
- Implement rule-based checks for conditions such as calibration validity or expired calibration records.

---

## Internship Context
The enhancements in this repository were developed as part of an internship project at: **CSIR – National Physical Laboratory (CSIR-NPL)**
The work involved understanding an existing IoT sensor data management system, identifying functional gaps, debugging backend and frontend issues, and developing structured improvements for authentication and calibration data management.

---

## Author
  **Nitya Gosain**
  
  - *B.Tech Computer Science and Engineering* 
  - *Intern, CSIR-National Physical Laboratory*
  - *Duration: 6 July, 2026 to 3 September,2026*
