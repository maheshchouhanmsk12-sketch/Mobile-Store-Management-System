# Mobile Store Management System (PHP 8.2 + Render + Cloudflare D1)

A full-stack **Mobile Store Management System** built with PHP 8.2, Apache, Bootstrap 4 / AdminLTE, and **Cloudflare D1 (SQLite over REST API)**, configured for **1-click cloud deployment on Render**.

---

## Live Application Links

- **Live App URL (Render):** https://mobile-store-management-system.onrender.com/
- **1-Click Database Setup & Health Check:** https://mobile-store-management-system.onrender.com/db_setup.php
- **Health Check JSON:** https://mobile-store-management-system.onrender.com/db_setup.php?health=1
- **Admin Login Page:** https://mobile-store-management-system.onrender.com/admin/login.php
- **Storefront Home:** https://mobile-store-management-system.onrender.com/index.php

---

## Default Login Credentials

### Admin Panel (`/admin/login.php`)
- **Login URL:** https://mobile-store-management-system.onrender.com/admin/login.php
- **Admin Username (ID):** `admin`
- **Admin Password:** `admin123`

> **Security Tip:** After logging in, please change the default admin password from **My Account** (`admin/index.php?page=user`).

### Sample Customer Account (Storefront)
- **Login URL:** https://mobile-store-management-system.onrender.com/ (click **Login** in top navbar)
- **Email:** `cblake@gmail.com`
- **Password:** `cblake`
- Or create a new customer account directly using **Login -> Create Account** on the storefront.

---

## Cloudflare D1 Environment Variables (Render)

Set the following Environment Variables in your **Render Web Service -> Environment**:

| Variable | Example / Value | Description |
| --- | --- | --- |
| `DB_DRIVER` | `d1` | Selects Cloudflare D1 REST API driver |
| `CF_API_TOKEN` | `cfat_...` | Cloudflare API Token with **Account -> D1 -> Edit** permission |
| `CF_ACCOUNT_ID` | `f10a32d24b82986f64eeda5774e74ea3` | Cloudflare Account ID |
| `CF_D1_DATABASE_ID` | `cde22584-4075-42ec-8c2a-5e3915f681f4` | Cloudflare D1 Database UUID |
| `BASE_URL` | `https://<your-render-app>.onrender.com/` | Public base URL (auto-detected if omitted) |

---

## Cloud Deployment Guide (Render + Cloudflare D1)

1. **Create Cloudflare D1 Database & API Token:**
   - In Cloudflare Dashboard -> **Storage & Databases -> D1 SQL Database**, create a database (e.g., `mobile-store-management-system`) and copy its **Database ID** and your **Account ID**.
   - Under **My Profile / Account API Tokens**, create an API Token with **Account -> D1 -> Edit** permission.

2. **Deploy on Render:**
   - Connect this GitHub repository in [Render](https://dashboard.render.com/) using **Blueprint** (`render.yaml`) or **Web Service (Docker)**.
   - Add `DB_DRIVER`, `CF_API_TOKEN`, `CF_ACCOUNT_ID`, `CF_D1_DATABASE_ID` (and optional `BASE_URL`) in Render Environment Variables.
   - Render builds the `php:8.2-apache` Docker container and runs `start.sh`.

3. **Import Database in 1 Click:**
   - Open `https://<your-render-url>/db_setup.php` in your browser.
   - Verify **D1 Connected** status is green.
   - Click **1-Click Import Database** to import `mobile_store/mobile_store/database/mobile_store_d1.sql`.
   - Click **Go to Admin Login** and sign in with `admin` / `admin123`.

---

## Project Modifications & Architecture Summary

- **`mobile_store/mobile_store/classes/D1Client.php`**: Cloudflare D1 REST API client (`D1Connection` + `D1Result`) with MySQLi-compatible interface and automatic MySQL-to-SQLite query translation (`INSERT ... SET`, `CONCAT()`, `UNIX_TIMESTAMP()`, `ORDER BY RAND()`, `SHOW TABLES`).
- **`mobile_store/mobile_store/classes/DBConnection.php`**: Uses `D1Connection` when `DB_DRIVER=d1` (auto-selected when Cloudflare credentials are present), with MySQLi fallback.
- **`mobile_store/mobile_store/database/mobile_store_d1.sql`**: SQLite/D1 schema, `AFTER UPDATE` triggers for `date_updated`, and seed data.
- **`mobile_store/mobile_store/db_setup.php`**: Visual 1-click Cloudflare D1 health checker, SQLite dump importer, and `/db_setup.php?health=1` JSON endpoint.
- **`mobile_store/mobile_store/initialize.php`**: `.env` file support + Cloudflare D1 environment configuration + HTTPS reverse-proxy-aware `base_url` detection.
