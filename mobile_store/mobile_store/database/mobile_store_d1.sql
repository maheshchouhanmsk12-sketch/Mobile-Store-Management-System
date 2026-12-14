-- Cloudflare D1 (SQLite) Schema & Seed Dump
-- Converted from mobile_store_db.sql for Mobile Store Management System

-- --------------------------------------------------------
-- Table structure for table `brands`
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `brands` (
  `id` INTEGER PRIMARY KEY AUTOINCREMENT,
  `name` TEXT NOT NULL,
  `description` TEXT DEFAULT NULL,
  `status` INTEGER NOT NULL DEFAULT 1,
  `date_created` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

INSERT OR IGNORE INTO `brands` (`id`, `name`, `description`, `status`, `date_created`) VALUES
(1, 'Apple', 'Apple Company', 1, '2021-08-30 10:33:53'),
(2, 'Huaweii', 'Huaweii Company', 1, '2021-08-30 10:34:12'),
(3, 'Samsung', 'Samsung Company', 1, '2021-08-30 10:34:22'),
(4, 'Vivo', 'Vivo Company', 1, '2021-08-30 10:34:38'),
(5, 'Nokia', 'Nokia Company', 1, '2021-08-30 10:35:00'),
(6, 'Xiaomi', 'Xiaomi Company', 1, '2021-08-30 10:35:26'),
(7, 'MyPhone', 'MyPhone Company', 1, '2021-08-30 10:35:43');

-- --------------------------------------------------------
-- Table structure for table `cart`
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `cart` (
  `id` INTEGER PRIMARY KEY AUTOINCREMENT,
  `client_id` INTEGER NOT NULL,
  `inventory_id` INTEGER NOT NULL,
  `price` REAL NOT NULL,
  `quantity` INTEGER NOT NULL,
  `date_created` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- --------------------------------------------------------
-- Table structure for table `categories`
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `categories` (
  `id` INTEGER PRIMARY KEY AUTOINCREMENT,
  `category` TEXT NOT NULL,
  `description` TEXT DEFAULT NULL,
  `status` INTEGER NOT NULL DEFAULT 1,
  `date_created` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

INSERT OR IGNORE INTO `categories` (`id`, `category`, `description`, `status`, `date_created`) VALUES
(1, 'Smart Phone', 'Smart Phone Products', 1, '2021-08-30 10:52:25'),
(2, 'Accessories', 'Phone Accessories', 1, '2021-08-30 10:52:49'),
(3, 'Mobile Hardware', 'Mobile Hardware products', 1, '2021-08-30 10:53:31'),
(4, 'External Storage', 'External Storage Products', 1, '2021-08-30 10:54:34');

-- --------------------------------------------------------
-- Table structure for table `clients`
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `clients` (
  `id` INTEGER PRIMARY KEY AUTOINCREMENT,
  `firstname` TEXT NOT NULL,
  `lastname` TEXT NOT NULL,
  `gender` TEXT NOT NULL DEFAULT '',
  `contact` TEXT NOT NULL DEFAULT '',
  `email` TEXT NOT NULL,
  `password` TEXT NOT NULL,
  `default_delivery_address` TEXT NOT NULL DEFAULT '',
  `date_created` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

INSERT OR IGNORE INTO `clients` (`id`, `firstname`, `lastname`, `gender`, `contact`, `email`, `password`, `default_delivery_address`, `date_created`) VALUES
(1, 'Claire', 'Blake', 'Female', '09123456789', 'cblake@gmail.com', 'cd74fae0a3adf459f73bbf187607ccea', 'Sample Address', '2021-08-30 15:32:20');

-- --------------------------------------------------------
-- Table structure for table `inventory`
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `inventory` (
  `id` INTEGER PRIMARY KEY AUTOINCREMENT,
  `product_id` INTEGER NOT NULL,
  `quantity` REAL NOT NULL,
  `price` REAL NOT NULL,
  `date_created` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `date_updated` DATETIME DEFAULT NULL
);

INSERT OR IGNORE INTO `inventory` (`id`, `product_id`, `quantity`, `price`, `date_created`, `date_updated`) VALUES
(1, 1, 15, 74990, '2021-08-30 13:24:01', NULL),
(2, 2, 20, 69990, '2021-08-30 13:27:26', NULL),
(3, 3, 25, 350, '2021-08-30 15:42:20', NULL);

CREATE TRIGGER IF NOT EXISTS `trg_inventory_updated` AFTER UPDATE ON `inventory`
FOR EACH ROW WHEN NEW.`date_updated` IS OLD.`date_updated`
BEGIN
  UPDATE `inventory` SET `date_updated` = CURRENT_TIMESTAMP WHERE `id` = NEW.`id`;
END;

-- --------------------------------------------------------
-- Table structure for table `orders`
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `orders` (
  `id` INTEGER PRIMARY KEY AUTOINCREMENT,
  `client_id` INTEGER NOT NULL,
  `delivery_address` TEXT NOT NULL DEFAULT '',
  `payment_method` TEXT NOT NULL DEFAULT '',
  `order_type` INTEGER NOT NULL DEFAULT 1,
  `amount` REAL NOT NULL DEFAULT 0,
  `status` INTEGER NOT NULL DEFAULT 0,
  `paid` INTEGER NOT NULL DEFAULT 0,
  `date_created` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `date_updated` DATETIME DEFAULT NULL
);

INSERT OR IGNORE INTO `orders` (`id`, `client_id`, `delivery_address`, `payment_method`, `order_type`, `amount`, `status`, `paid`, `date_created`, `date_updated`) VALUES
(1, 1, 'Sample Address', 'Online Payment', 1, 75340, 1, 1, '2021-08-30 15:57:01', '2021-08-30 16:06:19');

CREATE TRIGGER IF NOT EXISTS `trg_orders_updated` AFTER UPDATE ON `orders`
FOR EACH ROW WHEN NEW.`date_updated` IS OLD.`date_updated`
BEGIN
  UPDATE `orders` SET `date_updated` = CURRENT_TIMESTAMP WHERE `id` = NEW.`id`;
END;

-- --------------------------------------------------------
-- Table structure for table `order_list`
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `order_list` (
  `id` INTEGER PRIMARY KEY AUTOINCREMENT,
  `order_id` INTEGER NOT NULL,
  `product_id` INTEGER NOT NULL,
  `quantity` INTEGER NOT NULL,
  `price` REAL NOT NULL,
  `total` REAL NOT NULL
);

INSERT OR IGNORE INTO `order_list` (`id`, `order_id`, `product_id`, `quantity`, `price`, `total`) VALUES
(1, 1, 1, 1, 74990, 74990),
(2, 1, 3, 1, 350, 350);

-- --------------------------------------------------------
-- Table structure for table `products`
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `products` (
  `id` INTEGER PRIMARY KEY AUTOINCREMENT,
  `brand_id` INTEGER NOT NULL,
  `category_id` INTEGER NOT NULL,
  `sub_category_id` INTEGER NOT NULL DEFAULT 0,
  `name` TEXT NOT NULL,
  `specs` TEXT NOT NULL DEFAULT '',
  `status` INTEGER NOT NULL DEFAULT 1,
  `date_created` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

INSERT OR IGNORE INTO `products` (`id`, `brand_id`, `category_id`, `sub_category_id`, `name`, `specs`, `status`, `date_created`) VALUES
(1, 1, 1, 0, 'iPhone Pro Max 12', '<ul class="techspecs-list" role="list" style="margin-right: 0px; margin-bottom: 0px; margin-left: 0px; padding: 0px; list-style: none;"><li role="listitem" style="margin: 0px; padding: 0px;">Super Retina XDR display</li><li role="listitem" style="margin: 0.4em 0px 0px; padding: 0px;">6.7‑inch (diagonal) all‑screen OLED display</li><li role="listitem" style="margin: 0.4em 0px 0px; padding: 0px;">2778‑by‑1284-pixel resolution at 458 ppi</li></ul><p class="typography-caption model-caption" style="margin: 0.8em 0px 0px; padding: 0px; line-height: 1.33337;">The iPhone 12 Pro Max display has rounded corners that follow a beautiful curved design, and these corners are within a standard rectangle. When measured as a standard rectangular shape, the screen is 6.68 inches diagonally (actual viewable area is less).</p><p style="margin: 0.8em 0px 0px; padding: 0px; line-height: 1.33337;"><br></p><ul class="techspecs-list" role="list" style="margin-right: 0px; margin-bottom: 0px; margin-left: 0px; padding: 0px; list-style: none;"><li role="listitem" style="margin: 0px; padding: 0px;">HDR display</li><li role="listitem" style="margin: 0.4em 0px 0px; padding: 0px;">True Tone</li><li role="listitem" style="margin: 0.4em 0px 0px; padding: 0px;">Wide color (P3)</li><li role="listitem" style="margin: 0.4em 0px 0px; padding: 0px;">Haptic Touch</li><li role="listitem" style="margin: 0.4em 0px 0px; padding: 0px;">2,000,000:1 contrast ratio (typical)</li><li role="listitem" style="margin: 0.4em 0px 0px; padding: 0px;">800 nits max brightness (typical); 1,200 nits max brightness (HDR)</li><li role="listitem" style="margin: 0.4em 0px 0px; padding: 0px;">Fingerprint-resistant oleophobic coating</li><li role="listitem" style="margin: 0.4em 0px 0px; padding: 0px;">Support for display of multiple languages and characters simultaneously</li></ul>', 1, '2021-08-30 12:19:22'),
(2, 3, 1, 0, 'Samsung Galaxy S21 Ultra 5G', '<p><p></p><p style="margin-right: 0px; margin-bottom: 0px; margin-left: 0px; padding: 0px; vertical-align: top; line-height: 1.25; text-align: center;"><span class="c_model_unit-type1" style="text-align: left; margin: 0px; padding: 0px; vertical-align: top; display: block; line-height: 1.3;">6.8"</span></p><p style="margin-right: 0px; margin-bottom: 0px; margin-left: 0px; padding: 0px; vertical-align: top; line-height: 1.25;">Edge Quad HD+</p><dl style="margin-right: 0px; margin-bottom: 0px; margin-left: 0px; padding: 0px; vertical-align: top; line-height: 1.25; text-align: center;"><dt class="c_model_unit-type3" style="text-align: left; margin: 40px 0px 0px; padding: 0px; vertical-align: top; line-height: 1.25;">Dimensions:</dt><dd style="text-align: left; margin-top: 10px; margin-right: 0px; margin-bottom: 0px; padding: 0px; vertical-align: top;">75.6x165.1x8.9mm</dd><dt class="c_model_unit-type3" style="text-align: left; margin: 40px 0px 0px; padding: 0px; vertical-align: top; line-height: 1.25;">Weight:</dt><dd style="text-align: left; margin-top: 10px; margin-right: 0px; margin-bottom: 0px; padding: 0px; vertical-align: top;">229g(mmW), 227g(sub6)</dd><dt class="c_model_unit-type3" style="text-align: left; margin: 40px 0px 0px; padding: 0px; vertical-align: top; line-height: 1.25;">Biometric Authentication:</dt></dl><p></p><p></p><dl style="margin-right: 0px; margin-bottom: 0px; margin-left: 0px; padding: 0px; vertical-align: top; line-height: 1.25; text-align: center;"><dt class="c_model_unit-type3" style="text-align: left; margin: 40px 0px 0px; padding: 0px; vertical-align: top; line-height: 1.25;">Ultrasonic Fingerprint Face recognition</dt></dl></p><h3 class="c_model_title-type1" style="margin-right: 0px; margin-bottom: 0px; margin-left: 0px; padding: 0px; vertical-align: top;">Super Smooth 120Hz Display</h3><p><p></p></p><dl style="margin-right: 0px; margin-bottom: 0px; margin-left: 0px; padding: 0px; vertical-align: top; line-height: 1.25; text-align: center;"><dt class="c_model_unit-type3" style="text-align: left; margin: 40px 0px 0px; padding: 0px; vertical-align: top; line-height: 1.25;"><p class="c_model_desc-type1" style="margin: 8px 0px 0px; padding: 0px; vertical-align: top;">Our smoothest scrolling screen keeps up with all your feeds.</p><h3 class="c_model_title-type1" style="margin-right: 0px; margin-bottom: 0px; margin-left: 0px; padding: 0px; vertical-align: top;">Durability</h3><p class="c_model_desc-type1" style="margin: 8px 0px 0px; padding: 0px; vertical-align: top;">Protected by the toughest Gorilla Glass yet and water and dust resistance.<span style="line-height: 1.2; position: relative; top: 0px; margin: 0px; padding: 0px; vertical-align: top;"><a href="https://www.samsung.com/ph/smartphones/galaxy-s21-ultra-5g/models/?cid=ph_paid_ppc_google_s-series_always-on_none_text_none_none_AG~Warm%20-%20S21%20Ultra%20-%20Specs_MK~ph_AT~ta_MD~w_AI~&amp;sem-palette-warm#desc-section" class="click_sup" title="See disclaimer" style="outline-offset: 0px; vertical-align: top;">2</a>,&nbsp;<a href="https://www.samsung.com/ph/smartphones/galaxy-s21-ultra-5g/models/?cid=ph_paid_ppc_google_s-series_always-on_none_text_none_none_AG~Warm%20-%20S21%20Ultra%20-%20Specs_MK~ph_AT~ta_MD~w_AI~&amp;sem-palette-warm#desc-section" class="click_sup" title="See disclaimer" style="outline-offset: 0px; vertical-align: top;">3</a></span></p></dt></dl>', 1, '2021-08-30 13:15:11'),
(3, 1, 2, 2, 'iPhone Pro Max 12 Case Cover', '<p style="margin-right: 0px; margin-bottom: 15px; margin-left: 0px; padding: 0px; text-align: justify; color: rgb(0, 0, 0); font-family: &quot;Open Sans&quot;, Arial, sans-serif;">Lorem ipsum dolor sit amet, consectetur adipiscing elit. Curabitur rhoncus posuere accumsan. Maecenas eget aliquam odio, ac vehicula leo. Praesent magna erat, consectetur elementum leo nec, ornare congue dolor. Sed tristique magna non lorem tristique, vitae dictum velit posuere. Aliquam in tempor dui, nec scelerisque mi. Interdum et malesuada fames ac ante ipsum primis in faucibus. Curabitur venenatis urna justo, eu dapibus diam venenatis vel. Proin tincidunt leo a elit mollis, in sollicitudin est iaculis. In metus urna, cursus non ullamcorper sed, cursus id velit. Nullam dui justo, gravida sit amet sollicitudin vel, tempor ac diam. Phasellus egestas quis metus in condimentum. Pellentesque non dapibus eros, eu facilisis ipsum. Cras suscipit metus iaculis, varius est eu, blandit metus. Mauris sed diam eros. Curabitur gravida pulvinar metus a euismod. Cras consequat metus eros, id tincidunt massa aliquam ut.</p><p style="margin-right: 0px; margin-bottom: 15px; margin-left: 0px; padding: 0px; text-align: justify; color: rgb(0, 0, 0); font-family: &quot;Open Sans&quot;, Arial, sans-serif;">Sed sit amet eleifend nisl. Aliquam ullamcorper nisl sed eros commodo cursus. Lorem ipsum dolor sit amet, consectetur adipiscing elit. Proin leo metus, malesuada ac viverra quis, placerat in magna. Morbi suscipit justo vitae tincidunt venenatis. Aliquam ex odio, sagittis quis tincidunt id, semper ut orci. Cras consequat dui vel vestibulum volutpat. Maecenas dapibus purus quis magna consectetur placerat. Donec porttitor massa eu lacus aliquet bibendum.</p><p style="margin-right: 0px; margin-bottom: 15px; margin-left: 0px; padding: 0px; text-align: justify; color: rgb(0, 0, 0); font-family: &quot;Open Sans&quot;, Arial, sans-serif;">Sed ut ex sed elit blandit ultrices. Curabitur non suscipit purus, eu facilisis felis. Proin ac nisl commodo, efficitur tortor mattis, elementum velit. Duis vel mattis justo. Pellentesque sodales, enim vel blandit vulputate, nunc nunc pretium dolor, vitae cursus massa erat consectetur ex. Donec varius tristique dui vitae semper. Quisque dictum volutpat vulputate. Morbi dui enim, auctor vel velit vel, sollicitudin scelerisque metus. Duis in turpis a elit luctus vestibulum.</p>', 1, '2021-08-30 15:42:08');

-- --------------------------------------------------------
-- Table structure for table `sales`
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `sales` (
  `id` INTEGER PRIMARY KEY AUTOINCREMENT,
  `order_id` INTEGER NOT NULL,
  `total_amount` REAL NOT NULL,
  `date_created` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

INSERT OR IGNORE INTO `sales` (`id`, `order_id`, `total_amount`, `date_created`) VALUES
(1, 1, 75340, '2021-08-30 15:57:01');

-- --------------------------------------------------------
-- Table structure for table `sub_categories`
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `sub_categories` (
  `id` INTEGER PRIMARY KEY AUTOINCREMENT,
  `parent_id` INTEGER NOT NULL,
  `sub_category` TEXT NOT NULL,
  `description` TEXT NOT NULL DEFAULT '',
  `status` INTEGER NOT NULL DEFAULT 1,
  `date_created` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

INSERT OR IGNORE INTO `sub_categories` (`id`, `parent_id`, `sub_category`, `description`, `status`, `date_created`) VALUES
(1, 3, 'Batteries', 'Mobile Batteries', 1, '2021-08-30 11:28:40'),
(2, 2, 'Phone Case Cover', 'Mobile Phones Cases', 1, '2021-08-30 11:29:15'),
(3, 4, 'Micro SD Card', 'Micro SD Cards', 1, '2021-08-30 11:29:40');

-- --------------------------------------------------------
-- Table structure for table `system_info`
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `system_info` (
  `id` INTEGER PRIMARY KEY AUTOINCREMENT,
  `meta_field` TEXT NOT NULL,
  `meta_value` TEXT NOT NULL
);

INSERT OR IGNORE INTO `system_info` (`id`, `meta_field`, `meta_value`) VALUES
(1, 'name', 'Mobile Store Management System - PHP'),
(6, 'short_name', 'MSMS-PHP'),
(11, 'logo', 'uploads/1630289100_mobile.jpg'),
(13, 'user_avatar', 'uploads/user_avatar.jpg'),
(14, 'cover', 'uploads/1630289280_wallpaper.jpg');

-- --------------------------------------------------------
-- Table structure for table `users`
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
  `id` INTEGER PRIMARY KEY AUTOINCREMENT,
  `firstname` TEXT NOT NULL,
  `lastname` TEXT NOT NULL,
  `username` TEXT NOT NULL,
  `password` TEXT NOT NULL,
  `avatar` TEXT DEFAULT NULL,
  `last_login` DATETIME DEFAULT NULL,
  `type` INTEGER NOT NULL DEFAULT 0,
  `date_added` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `date_updated` DATETIME DEFAULT NULL
);

INSERT OR IGNORE INTO `users` (`id`, `firstname`, `lastname`, `username`, `password`, `avatar`, `last_login`, `type`, `date_added`, `date_updated`) VALUES
(1, 'Adminstrator', 'Admin', 'admin', '0192023a7bbd73250516f069df18b500', 'uploads/1624240500_avatar.png', NULL, 1, '2021-01-20 14:02:37', '2021-06-21 09:55:07');

CREATE TRIGGER IF NOT EXISTS `trg_users_updated` AFTER UPDATE ON `users`
FOR EACH ROW WHEN NEW.`date_updated` IS OLD.`date_updated`
BEGIN
  UPDATE `users` SET `date_updated` = CURRENT_TIMESTAMP WHERE `id` = NEW.`id`;
END;
