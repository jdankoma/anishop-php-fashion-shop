CREATE TABLE IF NOT EXISTS categories (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  slug VARCHAR(140) NOT NULL UNIQUE,
  description VARCHAR(255) NOT NULL DEFAULT '',
  image VARCHAR(255) NOT NULL DEFAULT '',
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  category_id INT UNSIGNED NOT NULL,
  name VARCHAR(180) NOT NULL,
  slug VARCHAR(200) NOT NULL UNIQUE,
  description TEXT,
  price DECIMAL(10,2) NOT NULL,
  compare_at_price DECIMAL(10,2) DEFAULT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  is_featured TINYINT(1) NOT NULL DEFAULT 0,
  sort_order INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_items_category (category_id),
  INDEX idx_items_active (is_active, is_featured, created_at),
  CONSTRAINT fk_items_category FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS item_variants (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  item_id INT UNSIGNED NOT NULL,
  size VARCHAR(80) NOT NULL DEFAULT '',
  color VARCHAR(80) NOT NULL DEFAULT '',
  sku VARCHAR(120) NOT NULL DEFAULT '',
  price DECIMAL(10,2) DEFAULT NULL,
  stock INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE KEY uq_item_variant (item_id, size, color),
  INDEX idx_item_variants_item (item_id),
  CONSTRAINT fk_item_variants_item FOREIGN KEY (item_id) REFERENCES items(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS item_photos (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  item_id INT UNSIGNED NOT NULL,
  file_path VARCHAR(255) NOT NULL,
  alt_text VARCHAR(180) NOT NULL DEFAULT '',
  sort_order INT NOT NULL DEFAULT 0,
  is_primary TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_item_photos_item (item_id),
  CONSTRAINT fk_item_photos_item FOREIGN KEY (item_id) REFERENCES items(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS requests (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  customer_name VARCHAR(120) NOT NULL,
  phone VARCHAR(60) NOT NULL,
  location VARCHAR(180) NOT NULL DEFAULT '',
  note TEXT,
  status VARCHAR(30) NOT NULL DEFAULT 'new',
  subtotal DECIMAL(10,2) NOT NULL DEFAULT 0,
  total DECIMAL(10,2) NOT NULL DEFAULT 0,
  currency VARCHAR(10) NOT NULL DEFAULT 'GH₵',
  items_snapshot TEXT,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_requests_status (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS request_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  request_id INT UNSIGNED NOT NULL,
  item_id INT UNSIGNED DEFAULT NULL,
  variant_id INT UNSIGNED DEFAULT NULL,
  item_name VARCHAR(180) NOT NULL,
  variant_label VARCHAR(255) NOT NULL DEFAULT '',
  quantity INT NOT NULL,
  unit_price DECIMAL(10,2) NOT NULL,
  line_total DECIMAL(10,2) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_request_items_request (request_id),
  CONSTRAINT fk_request_items_request FOREIGN KEY (request_id) REFERENCES requests(id) ON DELETE CASCADE,
  CONSTRAINT fk_request_items_item FOREIGN KEY (item_id) REFERENCES items(id) ON DELETE SET NULL,
  CONSTRAINT fk_request_items_variant FOREIGN KEY (variant_id) REFERENCES item_variants(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS admin_users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(80) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  display_name VARCHAR(120) NOT NULL DEFAULT '',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  last_login_at TIMESTAMP NULL DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS settings (
  setting_key VARCHAR(80) PRIMARY KEY,
  setting_value TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO categories (name, slug, description, sort_order) VALUES
('Wigs', 'wigs', 'Human hair and beauty wigs', 1),
('Clothes', 'clothes', 'Dresses, tops and everyday fashion', 2),
('Shoes', 'shoes', 'Heels, sandals and elegant footwear', 3),
('Bags', 'bags', 'Handbags, clutches and travel bags', 4),
('Cosmetics', 'cosmetics', 'Makeup and beauty essentials', 5),
('Accessories', 'accessories', 'Jewellery, hair and finishing pieces', 6);

INSERT INTO items (category_id, name, slug, description, price, compare_at_price, is_featured, sort_order) VALUES
(1, 'Silky Straight Wig', 'silky-straight-wig', 'Soft, natural-looking straight wig with a breathable cap.', 850.00, 1000.00, 1, 1),
(2, 'Evening Midi Dress', 'evening-midi-dress', 'Elegant midi dress for dinners, parties and events.', 420.00, NULL, 1, 2),
(3, 'Classic Block Heel', 'classic-block-heel', 'Comfortable block heel with a polished finish.', 380.00, 450.00, 0, 3),
(4, 'Everyday Leather Bag', 'everyday-leather-bag', 'Structured everyday bag with room for daily essentials.', 520.00, NULL, 1, 4),
(5, 'Velvet Matte Lipstick', 'velvet-matte-lipstick', 'Long-wear velvet lipstick in a rich neutral shade.', 95.00, NULL, 0, 5),
(6, 'Gold Layered Necklace', 'gold-layered-necklace', 'Delicate layered necklace for everyday styling.', 160.00, NULL, 0, 6);

INSERT INTO item_variants (item_id, size, color, stock) VALUES
(1, '', 'Natural Black', 12),
(1, '', 'Dark Brown', 8),
(2, 'S', 'Black', 5),
(2, 'M', 'Black', 10),
(2, 'L', 'Navy', 4),
(3, '36', 'Black', 6),
(3, '38', 'Black', 9),
(3, '40', 'Nude', 3),
(4, '', 'Tan', 7),
(4, '', 'Black', 11),
(5, '', 'Ruby', 20),
(5, '', 'Mocha', 15),
(6, '', 'Gold', 18),
(6, '', 'Rose Gold', 9);

INSERT INTO item_photos (item_id, file_path, alt_text, sort_order, is_primary) VALUES
(1, 'assets/img/placeholder.svg', 'Silky Straight Wig', 0, 1),
(2, 'assets/img/placeholder.svg', 'Evening Midi Dress', 0, 1),
(3, 'assets/img/placeholder.svg', 'Classic Block Heel', 0, 1),
(4, 'assets/img/placeholder.svg', 'Everyday Leather Bag', 0, 1),
(5, 'assets/img/placeholder.svg', 'Velvet Matte Lipstick', 0, 1),
(6, 'assets/img/placeholder.svg', 'Gold Layered Necklace', 0, 1);
