# STORA - University Inventory Management System

A complete university inventory management system with secure user authentication, role-based access control, and admin user management.

## 🚀 Features

### 🔐 Authentication & Security

- **User Registration** with email verification
- **Secure Login** with password hashing (`password_hash` / `password_verify`)
- **Email Verification** — new users must verify email before full access
- **Forgot Password** — secure token-based password reset (1-hour expiry)
- **Remember Me** — persistent login with rotating secure tokens (30-day expiry)
- **Rate Limiting** — 5 failed login attempts → 15-minute IP & account lockout
- **Session Timeout** — automatic logout after 30 minutes of inactivity
- **CSRF Protection** — tokens on all forms to prevent cross-site request forgery
- **Password Strength Policy** — 8+ chars, uppercase, lowercase, number, special character

### 👥 Role-Based Access Control (RBAC)

| Role                | Dashboard                      | Permissions                     |
| ------------------- | ------------------------------ | ------------------------------- |
| **Admin**           | `index.php`                    | Full access, manage all users   |
| **Department Head** | `DepartmentHead/dashboard.php` | Manage department inventory     |
| **Teacher**         | `Teacher/dashboard.php`        | Request and use inventory items |
| **Staff**           | `Teacher/dashboard.php`        | General staff access            |

### 👑 Admin Panel (`admin/manage_users.php`)

- Add new users with role and department selection
- Change existing user roles
- Delete users (cannot delete self)
- View all registered users with details

### 📦 Inventory Features

- Dashboard with stats cards and activity panels
- Stock overview and alerts
- Sidebar navigation with collapsible submenus
- Responsive design for desktop and mobile

## 🛠️ Tech Stack

- **Backend:** PHP 8.x (Native, no framework)
- **Database:** MySQL / MariaDB
- **Frontend:** HTML5, CSS3, JavaScript, Font Awesome 6.5
- **Web Server:** Apache (XAMPP)

## 📁 Folder Structure

```
inventry-project/
├── config/
│   ├── db.php              # Database connection & .env loader
│   └── security.php        # Security helpers (tokens, rate limit, CSRF, etc.)
├── admin/
│   ├── auth.php            # Admin-only access guard
│   ├── manage_users.php    # Add, change role, delete users
│   ├── users.php           # User listing
│   ├── create_admin.php    # Create first admin account
│   └── auth.php            # Admin session protection
├── auth/
│   └── check_role.php      # Role checking helper
├── Teacher/
│   └── dashboard.php       # Teacher & staff dashboard
├── DepartmentHead/
│   └── dashboard.php       # Department head dashboard
├── assets/
│   ├── css/dashboard.css
│   └── js/dashboard.js
├── database/
│   ├── stora.sql           # Original schema
│   └── migrate.sql         # Security columns migration
├── .env                    # Local environment (gitignored)
├── .env.example            # Environment template
├── login.php               # User login
├── signup.php              # User registration
├── verify-email.php        # Email verification
├── forgot-password.php     # Password reset request
├── reset-password.php      # Password reset form
├── logout.php              # Secure logout
└── index.php               # Admin dashboard
```

## 🗄️ Database Setup

### 1. Import Original Schema

In phpMyAdmin, create database `UniversityInventory` and import:

```
database/stora.sql
```

### 2. Run Security Migration

Add authentication security columns:

```
database/migrate.sql
```

This adds:

- `email_verified`, `email_verification_token`
- `password_reset_token`, `password_reset_expires`
- `failed_login_attempts`, `lockout_until`, `remember_token`
- New `login_attempts` table for IP-based rate limiting
- Default departments for signup dropdown

## ⚙️ Installation

1. **Clone the repository**

   ```bash
   git clone https://github.com/Ayush-gif4444/Inventry-Management-System.git
   cd Inventry-Management-System
   ```

2. **Configure environment**
   Copy `.env.example` to `.env` and edit:

   ```bash
   cp .env.example .env
   ```

   Update `DB_HOST`, `DB_PORT`, `DB_USERNAME`, `DB_PASSWORD`, `DB_DATABASE` as needed.

3. **Set up database**
   - Import `database/stora.sql`
   - Import `database/migrate.sql`

4. **Create first admin**
   Visit: `http://localhost/your-folder/create-admin.php`

5. **Start using**
   Visit: `http://localhost/your-folder/login.php`

## 🔧 Environment Variables (`.env`)

| Variable                | Default               | Description                                 |
| ----------------------- | --------------------- | ------------------------------------------- |
| `DB_HOST`               | `127.0.0.1`           | Database host                               |
| `DB_PORT`               | `3307`                | Database port                               |
| `DB_USERNAME`           | `root`                | Database username                           |
| `DB_PASSWORD`           | `""`                  | Database password                           |
| `DB_DATABASE`           | `UniversityInventory` | Database name                               |
| `APP_ENV`               | `development`         | `production` hides errors & enforces HTTPS  |
| `EMAIL_VERIFY_REQUIRED` | `false`               | Set to `true` to enforce email verification |

> ⚠️ `.env` is **gitignored** — never commit real credentials. Use `.env.example` as a template.

## 🔒 Security Highlights

- Passwords stored using `PASSWORD_DEFAULT` (bcrypt)
- CSRF tokens on all POST forms
- CSRF token validated on every state-changing request
- IP-based and per-user login attempt lockout
- Session fixation protection (`session_regenerate_id`)
- Secure, HttpOnly cookies for remember-me
- Email verification tokens hashed in database
- Password reset tokens expire after 1 hour

## 🧪 Testing Accounts

After running migrations and creating an admin via `create-admin.php`, you can:

1. Sign up new users at `/signup.php`
2. Log in as different roles at `/login.php`
3. Manage users as admin at `/admin/manage_users.php`

## 📄 License

This project is developed for educational/university inventory management purposes.

---

**Developed by:** Ayush-gif4444  
**Repository:** https://github.com/Ayush-gif4444/Inventry-Management-System

### 📋 Inventory Management Module

The Admin Inventory Management module includes:

- **Add Product** – Add new inventory products with item code, name, category, item type, unit, quantity, minimum stock level, and description.
- **Edit Product** – Update existing inventory product information.
- **Product Details** – View complete information about individual inventory products.
- **Category Management** – Create and manage inventory categories.
- **Category Status Management** – Activate and deactivate categories without permanently deleting them.
- **Category Validation** – Prevent duplicate category names.
- **Database Relationships** – Link inventory products with categories using foreign keys.
- **Product Types** – Support both Consumable and Asset inventory items.
- **Stock Information** – Store available quantities and minimum stock levels.
- **Dashboard Integration** – Inventory pages load within the existing dashboard layout, maintaining the sidebar and navigation structure.

### 🗂️ Inventory Database Tables

| Table             | Purpose                                                                         |
| ----------------- | ------------------------------------------------------------------------------- |
| `categories`      | Stores inventory category names, descriptions, and status.                      |
| `inventory_items` | Stores product details, category references, quantities, and stock information. |

**Important:** Categories are deactivated instead of permanently deleted to preserve existing product relationships and allow future reactivation.

CREATE DATABASE IF NOT EXISTS UniversityInventory;

USE UniversityInventory;

-- 1. INVENTORY CATEGORIES
CREATE TABLE IF NOT EXISTS categories (
category_id INT AUTO_INCREMENT PRIMARY KEY,
category_name VARCHAR(100) NOT NULL UNIQUE,
description TEXT,
status ENUM('active', 'inactive') DEFAULT 'active',
created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 2. INVENTORY ITEMS
CREATE TABLE IF NOT EXISTS inventory_items (
item_id INT AUTO_INCREMENT PRIMARY KEY,
item_code VARCHAR(50) UNIQUE,
item_name VARCHAR(150) NOT NULL,
category_id INT NOT NULL,
item_type ENUM('consumable', 'asset') NOT NULL,
unit VARCHAR(30) NOT NULL DEFAULT 'pieces',
quantity INT NOT NULL DEFAULT 0,
minimum_stock INT NOT NULL DEFAULT 0,
description TEXT,
status ENUM('active', 'inactive') DEFAULT 'active',
created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
ON UPDATE CURRENT_TIMESTAMP,

    CONSTRAINT fk_item_category
        FOREIGN KEY (category_id)
        REFERENCES categories(category_id)
        ON DELETE RESTRICT
        ON UPDATE CASCADE

) ENGINE=InnoDB;

## 📦 Purchase & Supplier Return Management

STORA includes a Purchase Management module that allows the administrator to manage supplier purchases, incoming inventory, and returns to suppliers.

### 1. Purchase Dashboard

- View purchase-related statistics.
- Monitor supplier purchase activities.
- Access purchase records and supplier return management.

### 2. Purchase Records

- Maintain records of products received from suppliers.
- Track supplier information and received quantities.
- Connect purchased products with the university inventory.

### 3. Return & Refund Management

- Record products returned to suppliers.
- Select products directly from the existing inventory.
- Record the supplier associated with each return.
- Track returned quantities, return dates, and reasons.
- Manage return statuses:
  - Pending
  - Approved
  - Rejected
  - Refunded
- Record refund amounts, methods, and dates.
- Process and track supplier refunds.
- View return records and refund information.

### 🔐 Security

- Uses the existing administrator authentication system.
- Uses CSRF tokens for form protection.
- Validates submitted information.
- Uses database transactions when processing approved returns.

---

## 🗄️ Database Setup – Purchase & Return Module

Before using the Return & Refund module, make sure the following tables exist:

- `inventory_items` – Existing inventory products table.
- `suppliers` – Supplier information table.
- `purchase_returns` – Supplier return records table.

### 1. Create Purchase Returns Table

Run this SQL in phpMyAdmin under the `UniversityInventory` database.

```sql
USE UniversityInventory;

CREATE TABLE IF NOT EXISTS purchase_returns (
    return_id INT AUTO_INCREMENT PRIMARY KEY,

    item_id INT NOT NULL,
    supplier_id INT NOT NULL,

    quantity INT NOT NULL,

    return_date DATE NOT NULL,
    reason TEXT,

    status VARCHAR(20) NOT NULL DEFAULT 'pending',

    refund_amount DECIMAL(12,2) DEFAULT 0.00,
    refund_method VARCHAR(50) DEFAULT NULL,
    refund_date DATE DEFAULT NULL,
    refund_status VARCHAR(20) DEFAULT 'pending',

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_return_item (item_id),
    INDEX idx_return_supplier (supplier_id),
    INDEX idx_return_status (status),

    CONSTRAINT fk_return_item
        FOREIGN KEY (item_id)
        REFERENCES inventory_items(item_id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,

    CONSTRAINT fk_return_supplier
        FOREIGN KEY (supplier_id)
        REFERENCES suppliers(supplier_id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
) ENGINE=InnoDB;
```

### 2. Required Supplier Table

The Return & Refund module expects the existing `suppliers` table to contain these columns:

| Column          | Purpose                     |
| --------------- | --------------------------- |
| `supplier_id`   | Primary key                 |
| `supplier_name` | Supplier's name             |
| `status`        | Active or inactive supplier |

**Important:** If your project already has a `suppliers` table, do not create another one. Check that its column names match the PHP code.

### 3. Return Status Values

| Status   | Meaning                          |
| -------- | -------------------------------- |
| Pending  | Return request recorded          |
| Approved | Return approved by administrator |
| Rejected | Return rejected by administrator |
| Refunded | Refund has been processed        |

### 4. Refund Information

The `purchase_returns` table stores:

- Refund amount
- Refund method
- Refund date
- Refund status

Refund processing records the refund in the database. It does not automatically transfer money to the supplier.

---

## ⚙️ Installation Notes

1. Start Apache and MySQL using XAMPP.
2. Open phpMyAdmin.
3. Select the `UniversityInventory` database.
4. Execute the purchase returns SQL above.
5. Confirm that the existing `inventory_items` and `suppliers` tables are available.
6. Open the STORA administrator dashboard.
7. Navigate to the Purchase Management section.

**Note:** The Purchase module uses the existing database connection and administrator dashboard. Do not create a separate database connection for this module.
