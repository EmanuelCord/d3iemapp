-- ============================================================================
-- D3IEM Soluciones - Esquema PostgreSQL para Supabase
-- Compatible con Supabase Postgres 15/16/17 (Transaction Pooler & Session Pooler)
-- Nota: La aplicación también crea estas tablas y datos iniciales
-- automáticamente al primer request vía includes/db.php.
-- Puedes ejecutar este script en Supabase -> SQL Editor para pre-crear
-- toda la estructura desde el panel web.
-- ============================================================================

CREATE TABLE IF NOT EXISTS users (
    id SERIAL PRIMARY KEY,
    username VARCHAR(100) NOT NULL UNIQUE,
    email VARCHAR(150) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role VARCHAR(50) NOT NULL DEFAULT 'Admin',
    first_name VARCHAR(100) DEFAULT 'D3IEM',
    last_name VARCHAR(100) DEFAULT '',
    gender VARCHAR(30) DEFAULT 'Hombre',
    birth_date VARCHAR(50) DEFAULT '23 Desember 2003',
    phone VARCHAR(60) DEFAULT '+54 9 362 456 2950',
    company VARCHAR(120) DEFAULT '',
    razon_social VARCHAR(150) DEFAULT '',
    cuit_cuil VARCHAR(60) DEFAULT '',
    address VARCHAR(200) DEFAULT 'Dirección Comercial',
    avatar VARCHAR(255) DEFAULT 'assets/img/avatars/cameron.webp',
    notify_all SMALLINT DEFAULT 0,
    notify_orders SMALLINT DEFAULT 0,
    notify_messages SMALLINT DEFAULT 0,
    notify_low_stock SMALLINT DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS products (
    id SERIAL PRIMARY KEY,
    sku VARCHAR(60) NOT NULL,
    name VARCHAR(150) NOT NULL,
    price NUMERIC(12,2) NOT NULL DEFAULT 0,
    stock INTEGER NOT NULL DEFAULT 0,
    category VARCHAR(100) NOT NULL DEFAULT 'Materiales de Construcción',
    subcategory VARCHAR(100) DEFAULT 'Cemento y Áridos',
    rating NUMERIC(3,1) DEFAULT 4.5,
    reviews_count INTEGER DEFAULT 0,
    is_favorite SMALLINT DEFAULT 0,
    description TEXT,
    bullet_1 VARCHAR(255),
    bullet_2 VARCHAR(255),
    bullet_3 VARCHAR(255),
    image VARCHAR(255) NOT NULL,
    image_2 VARCHAR(255) DEFAULT '',
    image_3 VARCHAR(255) DEFAULT '',
    image_4 VARCHAR(255) DEFAULT '',
    in_catalog SMALLINT DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS clients (
    id SERIAL PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    first_name VARCHAR(100) DEFAULT '',
    last_name VARCHAR(100) DEFAULT '',
    email VARCHAR(150) NOT NULL,
    phone VARCHAR(60) NOT NULL,
    gender VARCHAR(40) DEFAULT 'Male',
    birth_date VARCHAR(60) DEFAULT '23 Desember 2003',
    company VARCHAR(120) DEFAULT '',
    razon_social VARCHAR(150) DEFAULT '',
    cuit_cuil VARCHAR(60) DEFAULT '',
    address VARCHAR(200) DEFAULT 'Av. Colón 1200, Córdoba',
    password_hash VARCHAR(255) DEFAULT '',
    orders_count INTEGER NOT NULL DEFAULT 0,
    avatar VARCHAR(255) DEFAULT 'assets/img/avatars/cameron.webp',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS messages (
    id SERIAL PRIMARY KEY,
    owner_user_id INTEGER NOT NULL DEFAULT 0,
    owner_client_id INTEGER NOT NULL DEFAULT 0,
    owner_email VARCHAR(150) DEFAULT '',
    sender VARCHAR(150) NOT NULL,
    email VARCHAR(150) DEFAULT 'cliente@d3iem.com',
    label VARCHAR(60) DEFAULT '',
    subject VARCHAR(255) NOT NULL,
    body TEXT,
    folder VARCHAR(50) NOT NULL DEFAULT 'Principal',
    is_starred SMALLINT NOT NULL DEFAULT 0,
    is_checked SMALLINT NOT NULL DEFAULT 0,
    is_unread SMALLINT NOT NULL DEFAULT 1,
    time_label VARCHAR(40) NOT NULL DEFAULT '8:38 AM',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS orders (
    id SERIAL PRIMARY KEY,
    user_id INTEGER NOT NULL DEFAULT 0,
    client_id INTEGER NOT NULL DEFAULT 0,
    order_code VARCHAR(30) NOT NULL,
    client_name VARCHAR(150) NOT NULL,
    client_email VARCHAR(150) DEFAULT '',
    client_avatar VARCHAR(255) DEFAULT 'assets/img/avatars/emanuel.webp',
    address VARCHAR(255) NOT NULL,
    company VARCHAR(150) DEFAULT '',
    razon_social VARCHAR(150) DEFAULT '',
    cuit_cuil VARCHAR(60) DEFAULT '',
    order_date VARCHAR(60) NOT NULL,
    date_iso VARCHAR(20) NOT NULL DEFAULT '2026-02-14',
    quantity_label VARCHAR(80) NOT NULL,
    amount NUMERIC(12,2) NOT NULL DEFAULT 0,
    status VARCHAR(50) NOT NULL DEFAULT 'Completo',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS order_items (
    id SERIAL PRIMARY KEY,
    order_id INTEGER NOT NULL,
    sku VARCHAR(50) NOT NULL,
    product_name VARCHAR(150) NOT NULL,
    quantity INTEGER NOT NULL DEFAULT 1,
    unit_price NUMERIC(12,2) NOT NULL DEFAULT 0,
    total_price NUMERIC(12,2) NOT NULL DEFAULT 0
);

CREATE TABLE IF NOT EXISTS cart_items (
    id SERIAL PRIMARY KEY,
    session_key VARCHAR(120) NOT NULL DEFAULT '',
    product_id INTEGER NOT NULL DEFAULT 0,
    product_name VARCHAR(150) NOT NULL,
    unit_price NUMERIC(12,2) NOT NULL DEFAULT 0,
    stock_available INTEGER NOT NULL DEFAULT 8,
    quantity INTEGER NOT NULL DEFAULT 1,
    is_confirmed SMALLINT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS categories (
    id SERIAL PRIMARY KEY,
    name VARCHAR(100) NOT NULL UNIQUE,
    subcategories TEXT DEFAULT '',
    display_order INTEGER NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS password_resets (
    id SERIAL PRIMARY KEY,
    email VARCHAR(150) NOT NULL,
    channel VARCHAR(30) NOT NULL DEFAULT 'email',
    token_hash VARCHAR(255) NOT NULL,
    expires_at INTEGER NOT NULL,
    used SMALLINT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS pos_sales (
    id SERIAL PRIMARY KEY,
    order_id INTEGER NOT NULL DEFAULT 0,
    client_id INTEGER NOT NULL DEFAULT 0,
    client_name VARCHAR(150) NOT NULL DEFAULT 'Consumidor Final',
    client_email VARCHAR(150) DEFAULT '',
    product_id INTEGER NOT NULL DEFAULT 0,
    concept VARCHAR(200) NOT NULL,
    quantity INTEGER NOT NULL DEFAULT 1,
    payment_method VARCHAR(60) NOT NULL DEFAULT 'Efectivo',
    gross_amount NUMERIC(12,2) NOT NULL DEFAULT 0,
    discount_amount NUMERIC(12,2) NOT NULL DEFAULT 0,
    voucher_code VARCHAR(60) DEFAULT '',
    net_amount NUMERIC(12,2) NOT NULL DEFAULT 0,
    receipt_number VARCHAR(100) DEFAULT '',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS sessions (
    id VARCHAR(128) PRIMARY KEY,
    data TEXT NOT NULL,
    last_activity INTEGER NOT NULL
);

CREATE INDEX IF NOT EXISTS idx_products_sku ON products (sku);
CREATE INDEX IF NOT EXISTS idx_clients_email ON clients (LOWER(email));
CREATE INDEX IF NOT EXISTS idx_orders_code ON orders (order_code);
CREATE INDEX IF NOT EXISTS idx_order_items_order_id ON order_items (order_id);
CREATE INDEX IF NOT EXISTS idx_cart_session_key ON cart_items (session_key);
CREATE INDEX IF NOT EXISTS idx_pos_sales_order_id ON pos_sales (order_id);
CREATE INDEX IF NOT EXISTS idx_sessions_last_activity ON sessions (last_activity);
