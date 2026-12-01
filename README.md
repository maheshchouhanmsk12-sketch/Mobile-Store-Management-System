# Mobile Store Management System (PHP 8.2 + Render + Aiven MySQL)

A full-stack **Mobile Store Management System** built with PHP 8.2, Apache, Bootstrap 4 / AdminLTE, and MySQL, configured for **1-click cloud deployment on Render** with **Aiven Cloud MySQL (SSL enforced)**.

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

## Aiven Cloud MySQL Environment Variables (Render)

Set the following Environment Variables in your **Render Web Service -> Environment**:

| Variable | Example / Value | Description |
| --- | --- | --- |
| `DB_SERVER` | `<your-service>.aivencloud.com` | Aiven MySQL Hostname |
| `DB_PORT` | `26284` *(your Aiven custom 5-digit port)* | Aiven MySQL Port |
| `DB_USERNAME` | `avnadmin` | Aiven MySQL Username |
| `DB_PASSWORD` | `<your-aiven-password>` | Aiven MySQL Password |
| `DB_NAME` | `mobile_store_db` | Dedicated isolated MySQL database name (auto-created by `db_setup.php` if missing) |
| `DB_SSL` | `true` | Enables `MYSQLI_CLIENT_SSL` required by Aiven |
| `BASE_URL` | `https://<your-render-app>.onrender.com/` | Public base URL (auto-detected if omitted) |

---

## Cloud Deployment Guide (Render + Aiven MySQL)

1. **Create Aiven MySQL Service:**
   - Sign in to [Aiven Console](https://console.aiven.io/) and create a **MySQL** service.
   - Copy the **Host**, **Port** (5-digit), **User** (`avnadmin`), and **Password**.
   - Use a dedicated database name like `mobile_store_db` (instead of `defaultdb`) so it stays isolated from other projects sharing the same Aiven MySQL service. `db_setup.php` will automatically create `mobile_store_db` if it does not exist yet.

2. **Deploy on Render:**
   - Connect this GitHub repository (`https://github.com/maheshchouhanmsk12-sketch/Mobile-Store-Management-System`) in [Render](https://dashboard.render.com/) using **Blueprint** (`render.yaml`) or **Web Service (Docker)**.
   - Add the Aiven MySQL environment variables listed above.
   - Render will build the `php:8.2-apache` Docker container and run `start.sh`.

3. **Import Database in 1 Click:**
   - Open `https://<your-render-url>/db_setup.php` in your browser.
   - Verify **DB Connected (SSL)** status is green.
   - Click **1-Click Import Database** to import `mobile_store/mobile_store/database/mobile_store_db.sql` (automatically handles `FOREIGN_KEY_CHECKS` and Aiven `sql_require_primary_key=ON`).
   - Click **Go to Admin Login** and sign in with `admin` / `admin123`.

---

## Project Modifications & Architecture Summary

- **`Dockerfile` & `start.sh`**: `php:8.2-apache` image with `mysqli`, `pdo_mysql`, `gd`, `zip`, `mod_rewrite`, `headers`; dynamic `$PORT` binding; Apache reverse-proxy fixes (`UseCanonicalName Off`, `UseCanonicalPhysicalPort Off`, `ServerName localhost`, `AllowOverride All`).
- **`render.yaml`**: Render Blueprint configuration with Docker runtime, health check path (`/db_setup.php?health=1`), and environment variable templates.
- **`mobile_store/mobile_store/initialize.php`**: Environment variable configuration + HTTPS reverse-proxy-aware `base_url` detection (strips internal `:10000` port).
- **`mobile_store/mobile_store/classes/DBConnection.php`**: PHP 8.2 constructor-initialized properties + `mysqli_init()` + `MYSQLI_CLIENT_SSL` + custom port support.
- **`mobile_store/mobile_store/classes/SystemSettings.php`, `Login.php`, `admin/home.php`, `home.php`, `inc/topBarNav.php`**: Null-safe `mysqli_result` checks and PHP 8.2 type safety when the database is empty.
- **`mobile_store/mobile_store/.htaccess` & `admin/.htaccess`**: Smart port-stripping trailing slash rules and direct file routing (`admin/index.php`, `admin/login.php`).
- **`mobile_store/mobile_store/db_setup.php`**: Visual 1-click Aiven MySQL SSL health checker and SQL dump importer.
- **`.original` Backups**: Safe `.original` backups preserved for all modified original project files.
