<?php

declare(strict_types=1);

namespace App\Core;

use PDO;

/**
 * Automatic Database Migration & Schema Seeder
 * 
 * Automatically ensures required tables and default initial records
 * exist in the database without requiring manual phpMyAdmin SQL imports.
 */
class Migration
{
    /**
     * Run all migrations
     *
     * @return array Array of status logs
     */
    public static function run(): array
    {
        $db = Database::getConnection();
        $logs = [];

        // 1. Create 'admins' table if not exists
        $sqlAdmins = "CREATE TABLE IF NOT EXISTS `admins` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `name` VARCHAR(100) NOT NULL,
            `email` VARCHAR(150) NOT NULL UNIQUE,
            `password` VARCHAR(255) NOT NULL,
            `role` ENUM('super_admin', 'admin') NOT NULL DEFAULT 'admin',
            `status` ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX `idx_admin_email` (`email`),
            INDEX `idx_admin_status` (`status`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;";

        $db->exec($sqlAdmins);
        $logs[] = "Table 'admins' verified / created successfully.";

        // 2. Check if default super admin exists; if table is empty, auto-seed!
        $stmt = $db->query("SELECT COUNT(*) FROM `admins`");
        $count = (int)$stmt->fetchColumn();

        if ($count === 0) {
            $defaultPasswordHash = password_hash('Admin@123456', PASSWORD_BCRYPT);
            $seedStmt = $db->prepare(
                "INSERT INTO `admins` (`name`, `email`, `password`, `role`, `status`) 
                 VALUES (:name, :email, :password, :role, :status)"
            );
            $seedStmt->execute([
                ':name'     => 'Super Admin',
                ':email'    => 'admin@ponnostack.com',
                ':password' => $defaultPasswordHash,
                ':role'     => 'super_admin',
                ':status'   => 'active',
            ]);
            $logs[] = "Default Super Admin created: admin@ponnostack.com (Password: Admin@123456)";
        } else {
            $logs[] = "Admins already exist in database ({$count} accounts found).";
        }

        // 3. Create 'packages' table if not exists (Strictly 3 fixed packages)
        $sqlPackages = "CREATE TABLE IF NOT EXISTS `packages` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `slug` VARCHAR(50) NOT NULL UNIQUE,
            `name_bn` VARCHAR(100) NOT NULL,
            `name_en` VARCHAR(100) NOT NULL,
            `badge_bn` VARCHAR(100) NULL,
            `badge_en` VARCHAR(100) NULL,
            `price` INT UNSIGNED NOT NULL DEFAULT 200,
            `product_limit` INT NOT NULL DEFAULT 50,
            `billing_period_bn` VARCHAR(30) NOT NULL DEFAULT '/ মাস',
            `billing_period_en` VARCHAR(30) NOT NULL DEFAULT '/ month',
            `is_popular` TINYINT(1) NOT NULL DEFAULT 0,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX `idx_package_slug` (`slug`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;";

        $db->exec($sqlPackages);
        
        // Ensure product_limit column exists if upgraded from older schema
        $cols = $db->query("SHOW COLUMNS FROM `packages` LIKE 'product_limit'")->fetchAll();
        if (empty($cols)) {
            $db->exec("ALTER TABLE `packages` ADD COLUMN `product_limit` INT NOT NULL DEFAULT 50 AFTER `price`");
        }
        
        $logs[] = "Table 'packages' verified / created successfully.";

        // 4. Seed default 3 packages if table is empty
        $stmtPkg = $db->query("SELECT COUNT(*) FROM `packages`");
        $pkgCount = (int)$stmtPkg->fetchColumn();

        if ($pkgCount === 0) {
            $seedPkgStmt = $db->prepare(
                "INSERT INTO `packages` (`id`, `slug`, `name_bn`, `name_en`, `badge_bn`, `badge_en`, `price`, `product_limit`, `billing_period_bn`, `billing_period_en`, `is_popular`) 
                 VALUES 
                 (1, 'starter', 'স্ট্যান্ডার্ড প্যাকেজ', 'Standard Plan', 'সবচেয়ে জনপ্রিয়', 'Most Popular', 200, 50, '/ মাস', '/ month', 1),
                 (2, 'professional', 'প্রিমিয়াম প্যাকেজ', 'Premium Plan', 'গ্রোথ ফোকাস্ড', 'Growth Focused', 400, 100, '/ মাস', '/ month', 0),
                 (3, 'enterprise', 'এন্টারপ্রাইজ প্যাকেজ', 'Enterprise Plan', 'আনলিমিটেড স্কেল', 'Unlimited Scale', 800, 0, '/ মাস', '/ month', 0)"
            );
            $seedPkgStmt->execute();
            $logs[] = "Seeded 3 default packages: starter (৳200, 50 prods), professional (৳400, 100 prods), enterprise (৳800, Unlimited).";
        } else {
            $logs[] = "Packages already exist in database ({$pkgCount} packages found).";
        }

        // 5. Create 'tenants' table if not exists
        $sqlTenants = "CREATE TABLE IF NOT EXISTS `tenants` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `uuid` VARCHAR(36) NOT NULL UNIQUE,
            `name` VARCHAR(150) NOT NULL,
            `slug` VARCHAR(150) NOT NULL UNIQUE,
            `domain` VARCHAR(255) DEFAULT NULL,
            `admin_url` VARCHAR(255) DEFAULT NULL,
            `owner_name` VARCHAR(100) NOT NULL,
            `owner_email` VARCHAR(150) NOT NULL,
            `password` VARCHAR(255) NOT NULL,
            `owner_phone` VARCHAR(50) DEFAULT NULL,
            `address` TEXT DEFAULT NULL,
            `logo` VARCHAR(255) DEFAULT NULL,
            `banners` TEXT DEFAULT NULL,
            `currency` VARCHAR(10) DEFAULT 'BDT',
            `monthly_fee` INT UNSIGNED NOT NULL DEFAULT 200,
            `package_name` VARCHAR(100) DEFAULT 'স্ট্যান্ডার্ড প্যাকেজ',
            `package_slug` VARCHAR(50) DEFAULT 'starter',
            `product_limit` INT NOT NULL DEFAULT 50,
            `payment_method` VARCHAR(50) DEFAULT 'bKash',
            `payment_sender` VARCHAR(50) DEFAULT NULL,
            `payment_trx_id` VARCHAR(100) DEFAULT NULL,
            `billing_day` INT NOT NULL DEFAULT 10,
            `social_links` LONGTEXT DEFAULT NULL,
            `template_id` VARCHAR(50) NOT NULL DEFAULT 'template_1',
            `color_palette` VARCHAR(50) NOT NULL DEFAULT 'emerald',
            `subscription_ends_at` TIMESTAMP NULL DEFAULT NULL,
            `status` ENUM('payment_pending','setup_pending','active','suspended','expired','inactive') DEFAULT 'payment_pending',
            `source` ENUM('website','admin') NOT NULL DEFAULT 'website',
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX `idx_tenant_slug` (`slug`),
            INDEX `idx_tenant_uuid` (`uuid`),
            INDEX `idx_tenant_status` (`status`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;";
        $db->exec($sqlTenants);
        $logs[] = "Table 'tenants' verified / created successfully.";

        // 6. Create 'tenant_payments' table if not exists
        $sqlPayments = "CREATE TABLE IF NOT EXISTS `tenant_payments` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `invoice_no` VARCHAR(50) DEFAULT NULL UNIQUE,
            `tenant_id` INT UNSIGNED NOT NULL,
            `tenant_uuid` VARCHAR(36) NOT NULL,
            `store_name` VARCHAR(150) NOT NULL,
            `sender_number` VARCHAR(30) NOT NULL,
            `trx_id` VARCHAR(100) NOT NULL,
            `amount` INT UNSIGNED NOT NULL DEFAULT 200,
            `billing_month` VARCHAR(50) DEFAULT NULL,
            `payment_type` ENUM('initial','renewal','extension') DEFAULT 'renewal',
            `payment_method` VARCHAR(30) DEFAULT 'bKash',
            `status` ENUM('pending','approved','rejected') DEFAULT 'pending',
            `admin_note` TEXT DEFAULT NULL,
            `approved_at` TIMESTAMP NULL DEFAULT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX `idx_pay_tenant_uuid` (`tenant_uuid`),
            INDEX `idx_pay_status` (`status`),
            INDEX `idx_pay_invoice_no` (`invoice_no`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;";
        $db->exec($sqlPayments);

        // Ensure invoice_no column exists in tenant_payments
        $cols = $db->query("SHOW COLUMNS FROM `tenant_payments` LIKE 'invoice_no'")->fetchAll();
        if (empty($cols)) {
            $db->exec("ALTER TABLE `tenant_payments` ADD COLUMN `invoice_no` VARCHAR(50) DEFAULT NULL UNIQUE AFTER `id`");
            $rows = $db->query("SELECT `id`, `created_at` FROM `tenant_payments` WHERE `invoice_no` IS NULL ORDER BY `id` ASC")->fetchAll();
            foreach ($rows as $r) {
                $invNo = 'INV-' . date('Ym', strtotime($r['created_at'] ?? 'now')) . '-' . str_pad((string)$r['id'], 4, '0', STR_PAD_LEFT);
                $db->exec("UPDATE `tenant_payments` SET `invoice_no` = '{$invNo}' WHERE `id` = {$r['id']}");
            }
        }
        $logs[] = "Table 'tenant_payments' verified / created successfully.";

        // 7. Create 'contact_messages' table if not exists
        $sqlMessages = "CREATE TABLE IF NOT EXISTS `contact_messages` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `name` VARCHAR(150) NOT NULL,
            `email` VARCHAR(150) DEFAULT NULL,
            `phone` VARCHAR(50) NOT NULL,
            `subject` VARCHAR(255) DEFAULT NULL,
            `message` TEXT NOT NULL,
            `status` ENUM('unread','read','replied','archived') DEFAULT 'unread',
            `ip_address` VARCHAR(45) DEFAULT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX `idx_msg_status` (`status`),
            INDEX `idx_msg_created` (`created_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;";
        $db->exec($sqlMessages);
        $logs[] = "Table 'contact_messages' verified / created successfully.";

        // 8. Create 'delivery_charges' table if not exists
        $sqlDelivery = "CREATE TABLE IF NOT EXISTS `delivery_charges` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `uuid` VARCHAR(36) NOT NULL UNIQUE,
            `tenant_id` INT UNSIGNED NOT NULL,
            `tenant_uuid` VARCHAR(36) NOT NULL,
            `title` VARCHAR(150) NOT NULL,
            `code` VARCHAR(50) NOT NULL,
            `amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `description` VARCHAR(255) DEFAULT NULL,
            `is_default` TINYINT(1) NOT NULL DEFAULT 0,
            `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
            `sort_order` INT NOT NULL DEFAULT 0,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX `idx_del_tenant_uuid` (`tenant_uuid`),
            INDEX `idx_del_code` (`code`),
            INDEX `idx_del_status` (`status`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;";
        $db->exec($sqlDelivery);
        $logs[] = "Table 'delivery_charges' verified / created successfully.";

        // 9. Create 'categories' table if not exists
        $sqlCategories = "CREATE TABLE IF NOT EXISTS `categories` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `uuid` VARCHAR(36) NOT NULL UNIQUE,
            `tenant_id` INT UNSIGNED NOT NULL,
            `tenant_uuid` VARCHAR(36) NOT NULL,
            `name` VARCHAR(150) NOT NULL,
            `slug` VARCHAR(150) NOT NULL,
            `image` VARCHAR(255) DEFAULT NULL,
            `is_default` TINYINT(1) NOT NULL DEFAULT 0,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX `idx_cat_tenant_uuid` (`tenant_uuid`),
            INDEX `idx_cat_tenant_slug` (`tenant_uuid`, `slug`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;";
        $db->exec($sqlCategories);
        $logs[] = "Table 'categories' verified / created successfully.";

        // 10. Create 'products' table if not exists
        $sqlProducts = "CREATE TABLE IF NOT EXISTS `products` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `uuid` VARCHAR(36) NOT NULL UNIQUE,
            `tenant_id` INT UNSIGNED NOT NULL,
            `tenant_uuid` VARCHAR(36) NOT NULL,
            `category_uuid` VARCHAR(36) DEFAULT NULL,
            `name` VARCHAR(255) NOT NULL,
            `slug` VARCHAR(255) NOT NULL,
            `description` TEXT DEFAULT NULL,
            `main_price` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `retailer_price` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `discount_percent` INT NOT NULL DEFAULT 0,
            `discount_starts_at` DATETIME DEFAULT NULL,
            `discount_ends_at` DATETIME DEFAULT NULL,
            `stock` INT NOT NULL DEFAULT 0,
            `sizes` LONGTEXT DEFAULT NULL,
            `colors` LONGTEXT DEFAULT NULL,
            `images` LONGTEXT DEFAULT NULL,
            `status` ENUM('active','inactive') DEFAULT 'active',
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX `idx_prod_tenant_uuid` (`tenant_uuid`),
            INDEX `idx_prod_category_uuid` (`category_uuid`),
            INDEX `idx_prod_slug` (`slug`),
            INDEX `idx_prod_status` (`status`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;";
        $db->exec($sqlProducts);
        $logs[] = "Table 'products' verified / created successfully.";

        // 11. Create 'orders' table if not exists
        $sqlOrders = "CREATE TABLE IF NOT EXISTS `orders` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `uuid` VARCHAR(36) NOT NULL UNIQUE,
            `order_number` VARCHAR(50) NOT NULL UNIQUE,
            `tenant_id` INT UNSIGNED NOT NULL,
            `tenant_uuid` VARCHAR(36) NOT NULL,
            `customer_name` VARCHAR(150) NOT NULL,
            `customer_phone` VARCHAR(50) NOT NULL,
            `customer_email` VARCHAR(150) DEFAULT NULL,
            `division` VARCHAR(100) NOT NULL,
            `district` VARCHAR(100) NOT NULL,
            `upazilla` VARCHAR(100) NOT NULL,
            `delivery_address` TEXT NOT NULL,
            `delivery_zone` VARCHAR(50) DEFAULT 'inside_dhaka',
            `delivery_charge` DECIMAL(10,2) NOT NULL DEFAULT 60.00,
            `subtotal` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `total_cost` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `raw_profit` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `total_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `payment_method` VARCHAR(50) DEFAULT 'cash_on_delivery',
            `status` ENUM('pending', 'processing', 'delivered', 'cancel') DEFAULT 'pending',
            `notes` TEXT DEFAULT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX `idx_ord_tenant_uuid` (`tenant_uuid`),
            INDEX `idx_ord_number` (`order_number`),
            INDEX `idx_ord_status` (`status`),
            INDEX `idx_ord_created_at` (`created_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;";
        $db->exec($sqlOrders);
        $logs[] = "Table 'orders' verified / created successfully.";

        // 12. Create 'order_items' table if not exists
        $sqlOrderItems = "CREATE TABLE IF NOT EXISTS `order_items` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `order_id` INT UNSIGNED NOT NULL,
            `order_uuid` VARCHAR(36) NOT NULL,
            `product_id` INT UNSIGNED DEFAULT NULL,
            `product_uuid` VARCHAR(36) NOT NULL,
            `product_name` VARCHAR(255) NOT NULL,
            `product_image` VARCHAR(255) DEFAULT NULL,
            `size` VARCHAR(50) DEFAULT NULL,
            `color` VARCHAR(50) DEFAULT NULL,
            `unit_price` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `cost_price` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `unit_profit` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `quantity` INT NOT NULL DEFAULT 1,
            `total_price` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `total_cost` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `total_profit` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_item_order_uuid` (`order_uuid`),
            INDEX `idx_item_prod_uuid` (`product_uuid`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;";
        $db->exec($sqlOrderItems);
        $logs[] = "Table 'order_items' verified / created successfully.";

        // 13. Create 'vps_core_snapshots' table if not exists
        $sqlVpsCore = "CREATE TABLE IF NOT EXISTS `vps_core_snapshots` (
            `id` INT PRIMARY KEY DEFAULT 1,
            `agent_name` VARCHAR(100) NOT NULL DEFAULT 'ponnostack_agent',
            `agent_version` VARCHAR(32) DEFAULT NULL,
            `agent_status` VARCHAR(32) NOT NULL DEFAULT 'OFFLINE',
            `vps_status` VARCHAR(32) NOT NULL DEFAULT 'OFFLINE',
            `vps_mode` VARCHAR(32) DEFAULT NULL,
            `core_json` LONGTEXT DEFAULT NULL,
            `agent_json` LONGTEXT DEFAULT NULL,
            `last_heartbeat` TIMESTAMP NULL DEFAULT NULL,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;";
        $db->exec($sqlVpsCore);
        $logs[] = "Table 'vps_core_snapshots' verified / created successfully.";

        // 14. Create 'leads' table (Outreach Queue)
        $db->exec("CREATE TABLE IF NOT EXISTS `leads` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `page_name` VARCHAR(255) NOT NULL,
            `clean_url` VARCHAR(500) NOT NULL,
            `messenger_url` VARCHAR(500) NOT NULL,
            `niche` VARCHAR(100) DEFAULT 'General',
            `status` ENUM('Pending','Sent','Replied','Interested','Skipped','Closed') DEFAULT 'Pending',
            `notes` TEXT DEFAULT NULL,
            `sent_at` DATETIME DEFAULT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY `unique_leads_clean_url` (`clean_url`(191)),
            INDEX `idx_leads_status` (`status`),
            INDEX `idx_leads_created` (`created_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");
        $logs[] = "Table 'leads' verified / created successfully.";

        // 15. Create 'outreach_logs' table
        $db->exec("CREATE TABLE IF NOT EXISTS `outreach_logs` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `page_url` VARCHAR(500) NOT NULL,
            `page_name` VARCHAR(255) DEFAULT NULL,
            `template_used` VARCHAR(100) DEFAULT 'dm_with_link',
            `sent_date` DATE NOT NULL,
            `sent_time` TIME NOT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_ol_sent_date` (`sent_date`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");
        $logs[] = "Table 'outreach_logs' verified / created successfully.";

        // 16. Create 'keywords' table + seed defaults
        $db->exec("CREATE TABLE IF NOT EXISTS `keywords` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `method_type` ENUM('meta_ads','fb_search','google_maps') NOT NULL DEFAULT 'meta_ads',
            `keyword` VARCHAR(255) NOT NULL,
            `is_active` TINYINT(1) DEFAULT 1,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY `unique_kw` (`method_type`, `keyword`(150))
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");
        $kwCount = (int)$db->query("SELECT COUNT(*) FROM `keywords`")->fetchColumn();
        if ($kwCount === 0) {
            $db->exec("INSERT IGNORE INTO `keywords` (`method_type`, `keyword`) VALUES
                ('meta_ads', 'ক্যাশ অন ডেলিভারি'),
                ('meta_ads', 'অর্ডার করতে ইনবক্সে মেসেজ দিন'),
                ('meta_ads', 'সারা বাংলাদেশে হোম ডেলিভারি'),
                ('meta_ads', 'পাঞ্জাবি কালেকশন'),
                ('meta_ads', 'থ্রি পিস কালেকশন'),
                ('meta_ads', 'লেডিস হ্যান্ডব্যাগ'),
                ('meta_ads', 'জেন্টস লেদার জুতো'),
                ('meta_ads', 'অর্গানিক ফুড বিডি'),
                ('meta_ads', 'স্কিনকেয়ার প্রোডাক্টস'),
                ('meta_ads', 'স্মার্ট গ্যাজেট বিডি'),
                ('meta_ads', 'প্রিমিয়াম ওয়াচ কালেকশন'),
                ('meta_ads', 'সিল্ক শাড়ী অনলাইন শপ'),
                ('fb_search', 'অনলাইন শপ ঢাকা'),
                ('fb_search', 'লেডিস বুটিক বিডি'),
                ('fb_search', 'গ্যাজেট শপ বাংলাদেশ'),
                ('fb_search', 'স্কিনকেয়ার প্রোডাক্ট বিডি'),
                ('fb_search', 'পাঞ্জাবি অনলাইন শপ'),
                ('fb_search', 'হ্যান্ডিক্রাফট বিডি'),
                ('fb_search', 'জুতো কালেকশন বিডি'),
                ('fb_search', 'ব্যাগস অ্যান্ড এক্সেসরিজ বিডি')
            ");
        }
        $logs[] = "Table 'keywords' verified / created successfully.";

        // 17. Create 'ai_lead_staging' table
        $db->exec("CREATE TABLE IF NOT EXISTS `ai_lead_staging` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `batch_id` VARCHAR(100) NOT NULL,
            `page_name` VARCHAR(255) NOT NULL,
            `clean_url` VARCHAR(500) NOT NULL,
            `messenger_url` VARCHAR(500) NOT NULL,
            `keyword_matched` VARCHAR(255) DEFAULT NULL,
            `source` ENUM('meta_ads','fb_search','google_maps') NOT NULL DEFAULT 'fb_search',
            `niche` VARCHAR(120) DEFAULT 'General',
            `ai_reason` TEXT DEFAULT NULL,
            `status` ENUM('Staged','Imported','Rejected') NOT NULL DEFAULT 'Staged',
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY `unique_staging_clean_url` (`clean_url`(191)),
            INDEX `idx_staging_status` (`status`),
            INDEX `idx_staging_batch` (`batch_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");
        $logs[] = "Table 'ai_lead_staging' verified / created successfully.";

        // 18. Create 'lead_hunt_jobs' table
        $db->exec("CREATE TABLE IF NOT EXISTS `lead_hunt_jobs` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `batch_id` VARCHAR(100) NOT NULL UNIQUE,
            `keywords_json` TEXT NOT NULL,
            `sources_json` TEXT NOT NULL,
            `target_limit` INT NOT NULL DEFAULT 50,
            `status` ENUM('PENDING','RUNNING','COMPLETED','STOPPED','ERROR') NOT NULL DEFAULT 'PENDING',
            `found_count` INT NOT NULL DEFAULT 0,
            `staged_count` INT NOT NULL DEFAULT 0,
            `skipped_has_website` INT NOT NULL DEFAULT 0,
            `skipped_invalid` INT NOT NULL DEFAULT 0,
            `current_keyword` VARCHAR(255) DEFAULT NULL,
            `current_source` VARCHAR(64) DEFAULT NULL,
            `current_step` VARCHAR(500) DEFAULT NULL,
            `timeline_json` LONGTEXT DEFAULT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX `idx_lhj_status` (`status`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");
        $logs[] = "Table 'lead_hunt_jobs' verified / created successfully.";

        // 19. Create 'social_settings' table (Dept 2 · FB Auto-Poster config)
        $db->exec("CREATE TABLE IF NOT EXISTS `social_settings` (
            `id` INT PRIMARY KEY DEFAULT 1,
            `universal_prompt` TEXT NOT NULL,
            `caption_prompt` TEXT DEFAULT NULL,
            `image_design_prompt` TEXT DEFAULT NULL,
            `default_layout_preset` VARCHAR(64) NOT NULL DEFAULT 'minimal_saas',
            `daily_limit` INT NOT NULL DEFAULT 3,
            `slot_times_json` VARCHAR(255) NOT NULL DEFAULT '[\"10:00\",\"15:00\",\"20:00\"]',
            `fb_page_id` VARCHAR(120) DEFAULT '',
            `fb_page_access_token` TEXT DEFAULT NULL,
            `auto_publish_enabled` TINYINT(1) NOT NULL DEFAULT 1,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");
        foreach ([
            'caption_prompt' => "ALTER TABLE `social_settings` ADD COLUMN `caption_prompt` TEXT DEFAULT NULL AFTER `universal_prompt`",
            'image_design_prompt' => "ALTER TABLE `social_settings` ADD COLUMN `image_design_prompt` TEXT DEFAULT NULL AFTER `caption_prompt`",
            'default_layout_preset' => "ALTER TABLE `social_settings` ADD COLUMN `default_layout_preset` VARCHAR(64) NOT NULL DEFAULT 'minimal_saas' AFTER `image_design_prompt`",
            'fb_page_info_json' => "ALTER TABLE `social_settings` ADD COLUMN `fb_page_info_json` TEXT DEFAULT NULL AFTER `fb_page_access_token`",
            'published_total_count' => "ALTER TABLE `social_settings` ADD COLUMN `published_total_count` INT NOT NULL DEFAULT 0 AFTER `auto_publish_enabled`",
            'last_published_url' => "ALTER TABLE `social_settings` ADD COLUMN `last_published_url` VARCHAR(500) DEFAULT '' AFTER `published_total_count`",
            'last_published_at' => "ALTER TABLE `social_settings` ADD COLUMN `last_published_at` DATETIME DEFAULT NULL AFTER `last_published_url`",
        ] as $colName => $alterSql) {
            $colCheck = $db->query("SHOW COLUMNS FROM `social_settings` LIKE '{$colName}'")->fetch();
            if (!$colCheck) {
                $db->exec($alterSql);
            }
        }
        $defaultCaptionPrompt = "Brand: PonnoStack (ponnostack.shop) — Bangladesh's clean e-commerce website & COD order-management platform for Facebook (F-commerce) sellers.\n"
            . "Tone: Friendly natural Bengali/Banglish, scroll-stopping first-line hook, 3-4 crisp bullet benefits, clear CTA to visit ponnostack.shop or inbox now, 5 relevant BD hashtags.";
        $defaultImagePrompt = "Brand: PonnoStack (ponnostack.shop). Palette: Emerald green (#059669), crisp white (#ffffff), deep slate (#0f172a). Clean modern SaaS e-commerce graphic, sharp sans-serif headline, zero clutter, 1:1 square high-converting Facebook ad aesthetic.";
        $cntSocialCfg = (int)$db->query("SELECT COUNT(*) FROM `social_settings` WHERE `id` = 1")->fetchColumn();
        if ($cntSocialCfg === 0) {
            $insCfg = $db->prepare("INSERT INTO `social_settings` (`id`, `universal_prompt`, `caption_prompt`, `image_design_prompt`, `default_layout_preset`, `daily_limit`, `slot_times_json`) VALUES (1, ?, ?, ?, 'minimal_saas', 3, '[\"10:00\",\"15:00\",\"20:00\"]')");
            $insCfg->execute([$defaultCaptionPrompt, $defaultCaptionPrompt, $defaultImagePrompt]);
        } else {
            $updSeed = $db->prepare("UPDATE `social_settings` SET `caption_prompt` = COALESCE(NULLIF(`caption_prompt`, ''), ?), `image_design_prompt` = COALESCE(NULLIF(`image_design_prompt`, ''), ?) WHERE `id` = 1");
            $updSeed->execute([$defaultCaptionPrompt, $defaultImagePrompt]);
        }
        $logs[] = "Table 'social_settings' verified / created successfully.";

        // 20. Create 'social_posts' table (Dept 2 · FB Auto-Poster queue & monitor)
        $db->exec("CREATE TABLE IF NOT EXISTS `social_posts` (
            `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `status` ENUM('GENERATING','DRAFT','SCHEDULED','PUBLISHING','PUBLISHED','FAILED') NOT NULL DEFAULT 'GENERATING',
            `topic_hint` VARCHAR(255) DEFAULT '',
            `caption_hint` TEXT DEFAULT NULL,
            `image_hint` TEXT DEFAULT NULL,
            `layout_preset` VARCHAR(64) NOT NULL DEFAULT 'minimal_saas',
            `regenerate_mode` VARCHAR(32) NOT NULL DEFAULT 'both',
            `prompt_used` TEXT DEFAULT NULL,
            `caption` TEXT DEFAULT NULL,
            `image_url` VARCHAR(500) DEFAULT '',
            `image_prompt` TEXT DEFAULT NULL,
            `image_provider` VARCHAR(80) DEFAULT '',
            `regenerate_image_only` TINYINT(1) NOT NULL DEFAULT 0,
            `scheduled_date` DATE DEFAULT NULL,
            `slot_index` TINYINT NOT NULL DEFAULT 1,
            `scheduled_at_bdt` DATETIME DEFAULT NULL,
            `fb_post_id` VARCHAR(120) DEFAULT '',
            `fb_post_url` VARCHAR(500) DEFAULT '',
            `error_message` TEXT DEFAULT NULL,
            `published_at` DATETIME DEFAULT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX `idx_sp_status_sched` (`status`, `scheduled_at_bdt`),
            INDEX `idx_sp_date` (`scheduled_date`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");
        foreach ([
            'caption_hint' => "ALTER TABLE `social_posts` ADD COLUMN `caption_hint` TEXT DEFAULT NULL AFTER `topic_hint`",
            'image_hint' => "ALTER TABLE `social_posts` ADD COLUMN `image_hint` TEXT DEFAULT NULL AFTER `caption_hint`",
            'layout_preset' => "ALTER TABLE `social_posts` ADD COLUMN `layout_preset` VARCHAR(64) NOT NULL DEFAULT 'minimal_saas' AFTER `image_hint`",
            'regenerate_mode' => "ALTER TABLE `social_posts` ADD COLUMN `regenerate_mode` VARCHAR(32) NOT NULL DEFAULT 'both' AFTER `layout_preset`",
        ] as $colName => $alterSql) {
            $colCheck = $db->query("SHOW COLUMNS FROM `social_posts` LIKE '{$colName}'")->fetch();
            if (!$colCheck) {
                $db->exec($alterSql);
            }
        }
        $logs[] = "Table 'social_posts' verified / created successfully.";

        return $logs;
    }
}
