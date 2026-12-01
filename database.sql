-- Esquema MySQL / MariaDB para Hostinger
-- Base de datos: d3iem_app
-- Subdominio: d3iem.reaccionmedia.ar
-- Usuario Master Admin inicial: User: Reaccion | Password: @Reac4321

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- 1. Tabla de Usuarios
CREATE TABLE IF NOT EXISTS `users` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `username` VARCHAR(100) NOT NULL UNIQUE,
    `email` VARCHAR(150) NOT NULL UNIQUE,
    `password_hash` VARCHAR(255) NOT NULL,
    `role` VARCHAR(50) NOT NULL DEFAULT 'Admin',
    `first_name` VARCHAR(100) DEFAULT 'Cameron',
    `last_name` VARCHAR(100) DEFAULT 'Williamson',
    `gender` VARCHAR(30) DEFAULT 'Male',
    `birth_date` VARCHAR(50) DEFAULT '23 Desember 2003',
    `phone` VARCHAR(60) DEFAULT '+62 847 1723 1123',
    `company` VARCHAR(120) DEFAULT 'Indonesia',
    `address` VARCHAR(200) DEFAULT 'Parungkuda, Kab. Sukabumi',
    `avatar` VARCHAR(255) DEFAULT 'assets/img/avatars/cameron.webp',
    `notify_all` TINYINT(1) DEFAULT 0,
    `notify_orders` TINYINT(1) DEFAULT 0,
    `notify_messages` TINYINT(1) DEFAULT 0,
    `notify_low_stock` TINYINT(1) DEFAULT 1,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 2. Tabla de Productos
CREATE TABLE IF NOT EXISTS `products` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `sku` VARCHAR(60) NOT NULL,
    `name` VARCHAR(150) NOT NULL,
    `price` DECIMAL(12,2) NOT NULL DEFAULT 0,
    `stock` INT NOT NULL DEFAULT 0,
    `category` VARCHAR(100) NOT NULL DEFAULT 'Maquinas',
    `subcategory` VARCHAR(100) DEFAULT 'Piernas',
    `rating` DECIMAL(3,1) DEFAULT 4.5,
    `reviews_count` INT DEFAULT 0,
    `is_favorite` TINYINT(1) DEFAULT 0,
    `description` TEXT,
    `bullet_1` VARCHAR(255),
    `bullet_2` VARCHAR(255),
    `bullet_3` VARCHAR(255),
    `image` VARCHAR(255) NOT NULL,
    `image_2` VARCHAR(255) DEFAULT '',
    `image_3` VARCHAR(255) DEFAULT '',
    `image_4` VARCHAR(255) DEFAULT '',
    `in_catalog` TINYINT(1) DEFAULT 1,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 3. Tabla de Clientes
CREATE TABLE IF NOT EXISTS `clients` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(150) NOT NULL,
    `first_name` VARCHAR(100) DEFAULT '',
    `last_name` VARCHAR(100) DEFAULT '',
    `email` VARCHAR(150) NOT NULL,
    `phone` VARCHAR(60) NOT NULL,
    `gender` VARCHAR(40) DEFAULT 'Male',
    `birth_date` VARCHAR(60) DEFAULT '23 Desember 2003',
    `company` VARCHAR(120) DEFAULT 'D3IEM Soluciones',
    `address` VARCHAR(200) DEFAULT 'Av. Colón 1200, Córdoba',
    `password_hash` VARCHAR(255) DEFAULT '',
    `orders_count` INT NOT NULL DEFAULT 0,
    `avatar` VARCHAR(255) DEFAULT 'assets/img/avatars/cameron.webp',
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 4. Tabla de Mensajes
CREATE TABLE IF NOT EXISTS `messages` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `sender` VARCHAR(150) NOT NULL,
    `email` VARCHAR(150) DEFAULT 'cliente@d3iem.com',
    `label` VARCHAR(60) DEFAULT '',
    `subject` VARCHAR(255) NOT NULL,
    `body` TEXT,
    `folder` VARCHAR(50) NOT NULL DEFAULT 'Principal',
    `is_starred` TINYINT(1) NOT NULL DEFAULT 0,
    `is_checked` TINYINT(1) NOT NULL DEFAULT 0,
    `is_unread` TINYINT(1) NOT NULL DEFAULT 1,
    `time_label` VARCHAR(40) NOT NULL DEFAULT '8:38 AM',
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 5. Tabla de Pedidos
CREATE TABLE IF NOT EXISTS `orders` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `order_code` VARCHAR(30) NOT NULL,
    `client_name` VARCHAR(150) NOT NULL,
    `client_avatar` VARCHAR(255) DEFAULT 'assets/img/avatars/emanuel.webp',
    `address` VARCHAR(255) NOT NULL,
    `order_date` VARCHAR(60) NOT NULL,
    `date_iso` VARCHAR(20) NOT NULL DEFAULT '2026-02-14',
    `quantity_label` VARCHAR(80) NOT NULL,
    `amount` DECIMAL(12,2) NOT NULL DEFAULT 0,
    `status` VARCHAR(50) NOT NULL DEFAULT 'Completo',
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 6. Tabla de Items de Pedido
CREATE TABLE IF NOT EXISTS `order_items` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `order_id` INT NOT NULL,
    `sku` VARCHAR(50) NOT NULL,
    `product_name` VARCHAR(150) NOT NULL,
    `quantity` INT NOT NULL DEFAULT 1,
    `unit_price` DECIMAL(12,2) NOT NULL DEFAULT 0,
    `total_price` DECIMAL(12,2) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 7. Tabla de Carrito de Compras Cliente
CREATE TABLE IF NOT EXISTS `cart_items` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `product_id` INT NOT NULL DEFAULT 0,
    `product_name` VARCHAR(150) NOT NULL,
    `unit_price` DECIMAL(12,2) NOT NULL DEFAULT 0,
    `stock_available` INT NOT NULL DEFAULT 8,
    `quantity` INT NOT NULL DEFAULT 1,
    `is_confirmed` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 8. Tabla de Categorías y Subcategorías
CREATE TABLE IF NOT EXISTS `categories` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL UNIQUE,
    `subcategories` TEXT DEFAULT '',
    `display_order` INT NOT NULL DEFAULT 0,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO `categories` (`id`, `name`, `subcategories`, `display_order`) VALUES
(1, 'Bancos', '[\"Banco Específico\",\"Banco Libre\",\"Banco Regulable\",\"Olímpico\",\"Zona Media\"]', 1),
(2, 'Miembros Inferiores', '[\"Carga Directa\",\"Cinturón | Carga\",\"Dual Placas\",\"Glúteo Carga\",\"Pendular\",\"Prensa a Disco\",\"Selectorizada\",\"Sentadilla Guiada\",\"Sóleo\"]', 2),
(3, 'Palanca / Convergentes', '[\"Palanca | Carga\"]', 3),
(4, 'Racks y Estaciones', '[\"Accesorios Soporte\",\"Barra Guiada\",\"Biomecánica\",\"Estación Específica\",\"Estación Libre\",\"Estructura Libre\",\"Guiada Especial\",\"Torre Corporal\"]', 4),
(5, 'Selectorizada y Poleas', '[\"Crossover\",\"Estación Doble\",\"Torre Dual\",\"Torre Regulable\",\"Torre Simple\"]', 5);

-- Usuario Master Admin inicial: User: Reaccion | Password: @Reac4321
INSERT IGNORE INTO `users` (`username`, `email`, `password_hash`, `role`, `first_name`, `last_name`, `gender`, `birth_date`, `phone`, `company`, `address`, `avatar`, `notify_all`, `notify_orders`, `notify_messages`, `notify_low_stock`)
VALUES ('Reaccion', 'esteban_schiller@gmail.com', '$2y$10$iI098r5N1sS5nN81vI8ZheK9s2g0t8P9Q6d.m9rK7w7o1L7y0b9.W', 'Master Admin', 'Cameron', 'Williamson', 'Male', '23 Desember 2003', '+62 847 1723 1123', 'Indonesia', 'Parungkuda, Kab. Sukabumi', 'assets/img/avatars/cameron.webp', 0, 0, 0, 1);

SET FOREIGN_KEY_CHECKS = 1;

-- 8. Productos Reales del Catálogo D3IEM 2026
INSERT INTO `products` (`id`, `sku`, `name`, `price`, `stock`, `category`, `subcategory`, `rating`, `reviews_count`, `is_favorite`, `description`, `bullet_1`, `bullet_2`, `bullet_3`, `image`, `image_2`, `image_3`, `image_4`) VALUES
(1, 'HF-BNC-01', 'Banco Fijo 90°', 850.00, 12, 'Bancos', 'Banco Libre', 4.9, 28, 1, 'Diseñado para entrenar el tren superior con máxima estabilidad. El banco fijo 90° es un equipamiento de musculación orientado al desarrollo y fortalecimiento de hombros, brazos y torso. Cuenta con un respaldo fijo en posición vertical que brinda soporte a la zona lumbar y dorsal.', 'Respaldo y asiento ergonómicos', 'Construcción robusta para un uso diario intensivo', 'Compacto y funcional', 'assets/img/products/banco-fijo-90-1.jpg', 'assets/img/products/banco-fijo-90-2.jpg', 'assets/img/products/banco-fijo-90-3.jpg', 'assets/img/products/banco-fijo-90-4.jpg'),
(2, 'HF-BNC-02', 'Banco Fijo 180°', 790.00, 15, 'Bancos', 'Banco Libre', 4.8, 34, 0, 'El banco fijo 180° posee un respaldo fijo en posición completamente horizontal. Proporciona una base estable, segura y resistente para realizar ejercicios de fuerza, especialmente movimientos de empuje y trabajo con pesas libres para pectoral, remo y brazos.', 'Acero de alta resistencia', 'Materiales resistentes al desgaste y al sudor', 'Diseño compacto y funcional', 'assets/img/products/banco-fijo-180-1.jpg', 'assets/img/products/banco-fijo-180-2.jpg', 'assets/img/products/banco-fijo-180-3.jpg', 'assets/img/products/banco-fijo-180-4.jpg'),
(3, 'HF-BNC-03', 'Banco Multiangular 5 Posiciones', 1150.00, 10, 'Bancos', 'Banco Regulable', 5.0, 42, 1, 'Diseñado para realizar una amplia variedad de ejercicios de fuerza. Su sistema de regulación permite adaptar el ángulo del respaldo a las necesidades de cada ejercicio, facilitando el entrenamiento de pecho, hombros, brazos y espalda con gran versatilidad.', 'Capacidad de adaptación', 'Sistema de regulación en 5 posiciones', 'Diferentes ángulos de trabajo', 'assets/img/products/banco-multiangular-5-posiciones-1.jpg', 'assets/img/products/banco-multiangular-5-posiciones-2.jpg', 'assets/img/products/banco-multiangular-5-posiciones-3.jpg', 'assets/img/products/banco-multiangular-5-posiciones-4.jpg'),
(4, 'HF-BNC-04', 'Banco Bíceps Scott', 1280.00, 8, 'Bancos', 'Banco Específico', 4.9, 25, 0, 'Pensado para soportar cargas pesadas y entrenamientos continuos. Permite aislar y trabajar de forma intensa los bíceps reduciendo compensaciones musculares y concentrando el esfuerzo en la cabeza corta y braquial anterior.', 'Ergonomía y firmeza', 'Estructura robusta para cargas pesadas', 'Seguridad y estabilidad en cada repetición', 'assets/img/products/banco-biceps-scott-1.jpg', 'assets/img/products/banco-biceps-scott-2.jpg', 'assets/img/products/banco-biceps-scott-3.jpg', 'assets/img/products/banco-biceps-scott-4.jpg'),
(5, 'HF-BNC-05', 'Banco Inclinado de Aperturas para Pectorales', 1390.00, 7, 'Bancos', 'Banco Específico', 4.8, 19, 0, 'Destinado principalmente al trabajo de la musculatura del pecho, con especial participación de la porción superior del pectoral mayor. Su trayectoria controlada genera tensión y contracción óptima en los pectorales.', 'Ajuste del banco a una inclinación adecuada', 'Ajuste ergonómico para máxima comodidad', 'Durabilidad garantizada sin interrupciones', 'assets/img/products/banco-inclinado-de-aperturas-para-pectorales-1.jpg', 'assets/img/products/banco-inclinado-de-aperturas-para-pectorales-2.jpg', 'assets/img/products/banco-inclinado-de-aperturas-para-pectorales-3.jpg', 'assets/img/products/banco-inclinado-de-aperturas-para-pectorales-4.jpg'),
(6, 'HF-BNC-06', 'Banco de Abdominales', 920.00, 14, 'Bancos', 'Zona Media', 4.7, 22, 0, 'Pieza de equipamiento pensada para transformar la experiencia de entrenamiento de la zona media. La inclinación regulable y anclaje seguro de piernas logran un aislamiento puro de la faja abdominal.', 'Tapizado premium de alta densidad', 'Ruedas integradas para movilidad', 'Rodillos de sujeción ergonómicos', 'assets/img/products/banco-de-abdominales-1.jpg', 'assets/img/products/banco-de-abdominales-2.jpg', 'assets/img/products/banco-de-abdominales-3.jpg', 'assets/img/products/banco-de-abdominales-4.jpg'),
(7, 'HF-BNC-07', 'Banco de Híper Extensión', 1050.00, 9, 'Bancos', 'Zona Media', 4.9, 31, 0, 'Diseñado principalmente para trabajar la cadena posterior del cuerpo, especialmente la zona lumbar, glúteos e isquiotibiales mediante una extensión controlada del tronco con soporte anatómico de alto confort.', 'Ajuste ergonómico para máxima comodidad', 'Mantiene el movimiento controlado', 'Permite modificar la dificultad', 'assets/img/products/banco-de-hiper-extension-1.jpg', 'assets/img/products/banco-de-hiper-extension-2.jpg', 'assets/img/products/banco-de-hiper-extension-3.jpg', 'assets/img/products/banco-de-hiper-extension-4.jpg'),
(8, 'HF-BNC-08', 'Banco Plano Olímpico Press Pectorales', 1650.00, 6, 'Bancos', 'Olímpico', 5.0, 48, 1, 'Base del press de banca tradicional, ideal para fuerza y volumen muscular. Diseñado bajo exigentes estándares de calidad para distribuir la tensión de manera uniforme en el pecho, deltoides frontales y tríceps.', 'Estructura robusta de alto rendimiento', 'Diseño ergonómico profesional', 'Mayor seguridad y comodidad en cada ejercicio', 'assets/img/products/banco-plano-olimpico-press-pectorales-1.jpg', 'assets/img/products/banco-plano-olimpico-press-pectorales-2.jpg', 'assets/img/products/banco-plano-olimpico-press-pectorales-3.jpg', 'assets/img/products/banco-plano-olimpico-press-pectorales-4.jpg'),
(9, 'HF-BNC-09', 'Banco Inclinado Olímpico Press Pectorales', 1720.00, 5, 'Bancos', 'Olímpico', 4.9, 29, 0, 'Diseñado principalmente para ejecutar press inclinado con barra olímpica. La inclinación del respaldo modifica el ángulo de trabajo enfatizando la porción superior del pectoral mayor y deltoides anteriores.', 'Diseño para el uso más exigente', 'Superficie cómoda y resistente', 'Estabilidad asegurada para entrenar con confianza', 'assets/img/products/banco-inclinado-olimpico-press-pectorales-1.jpg', 'assets/img/products/banco-inclinado-olimpico-press-pectorales-2.jpg', 'assets/img/products/banco-inclinado-olimpico-press-pectorales-3.jpg', 'assets/img/products/banco-inclinado-olimpico-press-pectorales-4.jpg'),
(10, 'HF-BNC-10', 'Banco Declinado Olímpico Press Pectorales', 1780.00, 5, 'Bancos', 'Olímpico', 4.8, 26, 0, 'Configuración en posición descendente para enfatizar las fibras esternocostales inferiores del pectoral mayor. Soporta cargas progresivas con máxima estabilidad para desarrollo de fuerza y potencia.', 'Ajuste ergonómico para máxima comodidad', 'Durabilidad garantizada en alta carga', 'Resistencia extra para alta intensidad', 'assets/img/products/banco-declinado-olimpico-press-pectorales-1.jpg', 'assets/img/products/banco-declinado-olimpico-press-pectorales-2.jpg', 'assets/img/products/banco-declinado-olimpico-press-pectorales-3.jpg', 'assets/img/products/banco-declinado-olimpico-press-pectorales-4.jpg'),
(11, 'HF-PLN-01', 'Press Plano Convergente', 2100.00, 4, 'Palanca / Convergentes', 'Palanca | Carga', 4.9, 36, 1, 'Simula el press de banca plano con peso libre mediante un sistema de palancas guiadas convergentes independientes que acompaña el recorrido natural de los brazos hacia el centro del pecho.', 'Tapizado premium que proporciona comodidad y estabilidad', 'Estructura metálica sólida con brazos independientes', 'Amplia resistencia según el nivel de entrenamiento', 'assets/img/products/press-plano-convergente-1.jpg', 'assets/img/products/press-plano-convergente-2.jpg', 'assets/img/products/press-plano-convergente-3.jpg', 'assets/img/products/press-plano-convergente-4.jpg'),
(12, 'HF-PLN-02', 'Press de Pectorales Convergente Inclinado', 2250.00, 4, 'Palanca / Convergentes', 'Palanca | Carga', 5.0, 40, 1, 'Equipo plate-loaded con recorrido convergente hacia el centro del cuerpo que concentra el esfuerzo en la porción clavicular del pectoral superior con movimiento natural y seguro.', 'Movimiento convergente para trabajar pectorales con precisión', 'Construcción sólida plate-loaded a discos', 'Diseño exclusivo de alta gama biomecánica', 'assets/img/products/press-de-pectorales-convergente-inclinado-1.jpg', 'assets/img/products/press-de-pectorales-convergente-inclinado-2.jpg', 'assets/img/products/press-de-pectorales-convergente-inclinado-3.jpg', 'assets/img/products/press-de-pectorales-convergente-inclinado-4.jpg'),
(13, 'HF-PLN-03', 'Press Hombros Convergente RR', 2190.00, 5, 'Palanca / Convergentes', 'Palanca | Carga', 4.9, 32, 0, 'Combina la efectividad de la carga libre por discos con la seguridad de palancas articuladas. Acompaña el arco anatómico del hombro concentrando la carga en los deltoides.', 'Brazos articulados independientes unilaterales', 'Respaldo inclinado ergonómico', 'Movimiento convergente natural protector del manguito rotador', 'assets/img/products/press-hombros-convergente-rr-1.jpg', 'assets/img/products/press-hombros-convergente-rr-2.jpg', 'assets/img/products/press-hombros-convergente-rr-3.jpg', 'assets/img/products/press-hombros-convergente-rr-4.jpg'),
(14, 'HF-PLN-04', 'Plataforma Remo T', 1850.00, 6, 'Palanca / Convergentes', 'Palanca | Carga', 4.8, 27, 0, 'Destinado a ejercicios de tracción horizontal para desarrollar densidad y fuerza en la espalda, trapecios y dorsales con apoyo firme para los pies y gran amplitud de recorrido.', 'Fabricada en acero estructural reforzado', 'Plataforma inclinada y elevada antideslizante', 'Mayor resistencia y adherencia en cada tracción', 'assets/img/products/plataforma-remo-t-1.jpg', 'assets/img/products/plataforma-remo-t-2.jpg', 'assets/img/products/plataforma-remo-t-3.jpg', 'assets/img/products/plataforma-remo-t-4.jpg'),
(15, 'HF-PLN-05', 'Dorsalera Pendular Hammer', 2450.00, 3, 'Palanca / Convergentes', 'Palanca | Carga', 5.0, 45, 1, 'Máquina diseñada para fortalecer principalmente la espalda mediante movimientos pendulares de tracción con resistencia progresiva, facilitando el desarrollo del dorsal ancho.', 'Brazos de tracción independientes', 'Asiento y apoyos para piernas ergonómicos', 'Estructura pendular robusta para cargas elevadas', 'assets/img/products/dorsalera-pendular-hammer-1.jpg', 'assets/img/products/dorsalera-pendular-hammer-2.jpg', 'assets/img/products/dorsalera-pendular-hammer-3.jpg', 'assets/img/products/dorsalera-pendular-hammer-4.jpg'),
(16, 'HF-PLN-06', 'Fondera Unilateral', 2050.00, 5, 'Palanca / Convergentes', 'Palanca | Carga', 4.8, 21, 0, 'Maximiza el desarrollo del tren superior enfocándose de manera primordial en los tríceps, pectoral inferior y deltoides anteriores con empuje hacia abajo controlado.', 'Desarrollo simétrico unilateral independiente', 'Carga progresiva y segura a discos', 'Ergonomía superior en posición sentada', 'assets/img/products/fondera-unilateral-1.jpg', 'assets/img/products/fondera-unilateral-2.jpg', 'assets/img/products/fondera-unilateral-3.jpg', 'assets/img/products/fondera-unilateral-4.jpg'),
(17, 'HF-LEG-01', 'Prensa 45°', 2850.00, 4, 'Miembros Inferiores', 'Prensa a Disco', 5.0, 52, 1, 'Esencial para potenciar la fuerza y resistencia en piernas. Desplaza el carro sobre un plano inclinado de 45° con rodamientos lineales de alta precisión y distribución uniforme del esfuerzo.', 'Construcción robusta y resistente de alto rendimiento', 'Ajustes ergonómicos en respaldo y resistencia', 'Entrenamientos intensivos y estables para piernas', 'assets/img/products/prensa-45-1.jpg', 'assets/img/products/prensa-45-2.jpg', 'assets/img/products/prensa-45-3.jpg', 'assets/img/products/prensa-45-4.jpg'),
(18, 'HF-LEG-02', 'Prensa Pendular', 2950.00, 3, 'Miembros Inferiores', 'Pendular', 4.9, 38, 1, 'Sistema de movimiento pendular que permite un empuje controlado y focalizado en cuádriceps, glúteos e isquiotibiales con mínima compresión sobre las articulaciones.', 'Acero de alta resistencia estructural', 'Superficie de apoyo para pies de gran tamaño', 'Respaldo ergonómico que proporciona apoyo total a la espalda', 'assets/img/products/prensa-pendular-1.jpg', 'assets/img/products/prensa-pendular-2.jpg', 'assets/img/products/prensa-pendular-3.jpg', 'assets/img/products/prensa-pendular-4.jpg'),
(19, 'HF-LEG-03', 'Prensa Hack 45º', 2790.00, 4, 'Miembros Inferiores', 'Sentadilla Guiada', 5.0, 44, 1, 'Diseñada para sentadilla hack guiada, permitiendo alcanzar altos grados de flexión de rodilla para un estímulo profundo y potente en los cuádriceps protegiendo la zona lumbar.', 'Sistema de deslizamiento suave y seguro con rodamientos blindados', 'Respaldo ergonómico y hombreras acolchadas', 'Resistencia ajustable para todos los niveles', 'assets/img/products/prensa-hack-45-1.jpg', 'assets/img/products/prensa-hack-45-2.jpg', 'assets/img/products/prensa-hack-45-3.jpg', 'assets/img/products/prensa-hack-45-4.jpg'),
(20, 'HF-LEG-04', 'Hack Pendular Peso en Espalda', 3100.00, 3, 'Miembros Inferiores', 'Pendular', 4.9, 30, 0, 'Permite realizar sentadillas guiadas mediante arco pendular con carga en la parte posterior, reduciendo la necesidad de estabilizar peso libre y focalizando la potencia en piernas y glúteos.', 'Sistema de movimiento pendular biomecánico', 'Plataforma de apoyo amplia y antideslizante', 'Estructura robusta con carga posterior', 'assets/img/products/hack-pendular-peso-en-espalda-1.jpg', 'assets/img/products/hack-pendular-peso-en-espalda-2.jpg', 'assets/img/products/hack-pendular-peso-en-espalda-3.jpg', 'assets/img/products/hack-pendular-peso-en-espalda-4.jpg'),
(21, 'HF-LEG-05', 'Hack Pendular Multi Squat', 3250.00, 3, 'Miembros Inferiores', 'Pendular', 5.0, 35, 1, 'Equipo multifuncional para diferentes patrones de sentadilla y empuje de piernas, combinando la versatilidad de la hack squat con la suavidad de un mecanismo pendular.', 'Plataforma amplia para múltiples posiciones de pies', 'Mayor control y estabilidad en el movimiento pendular', 'Diseño ergonómico y estructura reforzada multifuncional', 'assets/img/products/hack-pendular-multi-squat-1.jpg', 'assets/img/products/hack-pendular-multi-squat-2.jpg', 'assets/img/products/hack-pendular-multi-squat-3.jpg', 'assets/img/products/hack-pendular-multi-squat-4.jpg'),
(22, 'HF-LEG-06', 'Belt Squat', 2450.00, 4, 'Miembros Inferiores', 'Cinturón | Carga', 4.9, 39, 1, 'Permite entrenar intensamente sentadillas y tren inferior suspendiendo la resistencia desde la cadera con cinturón, eliminando por completo la carga axial sobre la columna vertebral.', 'Comodidad total en el agarre y cinturón reforzado', 'Construcción sólida para entrenamientos pesados', 'Carga directa en cadera liberando columna y hombros', 'assets/img/products/belt-squat-1.jpg', 'assets/img/products/belt-squat-2.jpg', 'assets/img/products/belt-squat-3.jpg', 'assets/img/products/belt-squat-4.jpg'),
(23, 'HF-LEG-07', 'Sillón de Cuádriceps', 2600.00, 4, 'Miembros Inferiores', 'Selectorizada', 4.9, 41, 0, 'Alinea la rodilla con el eje de rotación de la máquina transmitiendo la tensión por cable de alta resistencia para un aislamiento limpio y concentrado del cuádriceps.', 'Estructura sólida de nivel profesional', 'Tapicería premium con acolchado anatómico', 'Rodillo ajustable y torre de placas selectorizada', 'assets/img/products/sillon-de-cuadriceps-1.jpg', 'assets/img/products/sillon-de-cuadriceps-2.jpg', 'assets/img/products/sillon-de-cuadriceps-3.jpg', 'assets/img/products/sillon-de-cuadriceps-4.jpg'),
(24, 'HF-LEG-08', 'Camilla de Isquios', 2650.00, 4, 'Miembros Inferiores', 'Selectorizada', 4.9, 37, 0, 'Posición ligeramente declinada que optimiza la contracción y el aislamiento de los isquiotibiales y glúteos, con movimiento suave y protección articular durante todo el recorrido.', 'Estructura de acero reforzado en negro mate', 'Tapicería ergonómica premium con posición declinada', 'Agarres de estabilización y selector rápido de carga', 'assets/img/products/camilla-de-isquios-1.jpg', 'assets/img/products/camilla-de-isquios-2.jpg', 'assets/img/products/camilla-de-isquios-3.jpg', 'assets/img/products/camilla-de-isquios-4.jpg'),
(25, 'HF-LEG-09', 'Gluteador', 2300.00, 5, 'Miembros Inferiores', 'Glúteo Carga', 4.8, 33, 0, 'Máquina diseñada para aislar y potenciar los glúteos mediante un movimiento biomecánico de extensión de cadera con soporte ergonómico para torso y agarres multiposición.', 'Mejora la fuerza de la cadera y extensión', 'Mayor estabilidad de la pelvis en cada repetición', 'Favorece el desarrollo muscular del glúteo mayor y medio', 'assets/img/products/gluteador-1.jpg', 'assets/img/products/gluteador-2.jpg', 'assets/img/products/gluteador-3.jpg', 'assets/img/products/gluteador-4.jpg'),
(26, 'HF-LEG-10', 'Hip Thrust Parado', 2150.00, 6, 'Miembros Inferiores', 'Carga Directa', 5.0, 46, 1, 'Diseñada para el trabajo de extensión de cadera en posición de pie con carga directa a discos, facilitando la activación máxima de los glúteos sin molestias lumbares.', 'Diseño ergonómico de apoyo frontal acolchado', 'Estructura robusta para uso profesional continuo', 'Mayor estabilidad y concentración durante el ejercicio', 'assets/img/products/hip-thrust-parado-1.jpg', 'assets/img/products/hip-thrust-parado-2.jpg', 'assets/img/products/hip-thrust-parado-3.jpg', 'assets/img/products/hip-thrust-parado-4.jpg'),
(27, 'HF-LEG-11', 'Sillón Dual Aductor / Abductor', 2750.00, 4, 'Miembros Inferiores', 'Dual Placas', 4.9, 42, 0, 'Permite realizar aducción (cierre de piernas hacia el centro) y abducción (apertura hacia afuera) con selector de placas de fácil acceso, optimizando espacio y versatilidad.', 'Estructura resistente y diseño ergonómico de rápida transición', 'Respaldo ergonómico con acolchado de alta durabilidad', 'Sistema dual de entrenamiento en un solo equipo', 'assets/img/products/sillon-dual-aductor-abductor-1.jpg', 'assets/img/products/sillon-dual-aductor-abductor-2.jpg', 'assets/img/products/sillon-dual-aductor-abductor-3.jpg', 'assets/img/products/sillon-dual-aductor-abductor-4.jpg'),
(28, 'HF-LEG-12', 'Abductor Parado a Discos', 2200.00, 5, 'Miembros Inferiores', 'Glúteo Carga', 4.9, 29, 1, 'Maximiza el aislamiento del glúteo medio y menor en posición de pie con apoyo frontal, permitiendo trabajar con grandes cargas de forma segura y focalizada.', 'Agarres multiposición antideslizantes', 'Chasis ultra robusto de alta durabilidad', 'Soporte ergonómico frontal que protege la zona lumbar', 'assets/img/products/abductor-parado-a-discos-1.jpg', 'assets/img/products/abductor-parado-a-discos-2.jpg', 'assets/img/products/abductor-parado-a-discos-3.jpg', 'assets/img/products/abductor-parado-a-discos-4.jpg'),
(29, 'HF-LEG-13', 'Pantorrillera Sentado', 1350.00, 8, 'Miembros Inferiores', 'Sóleo', 4.8, 24, 0, 'Aísla y fortalece de forma específica el músculo sóleo y pantorrillas mediante elevación controlada de talones con soporte acolchado sobre los muslos.', 'Asiento acolchado y almohadilla regulable en altura', 'Estructura de acero de alta resistencia', 'Plataforma antideslizante que proporciona máxima tracción', 'assets/img/products/pantorrillera-sentado-1.jpg', 'assets/img/products/pantorrillera-sentado-2.jpg', 'assets/img/products/pantorrillera-sentado-3.jpg', 'assets/img/products/pantorrillera-sentado-4.jpg'),
(30, 'HF-POL-01', 'Polea Dorsalera Simple', 2400.00, 5, 'Selectorizada y Poleas', 'Torre Simple', 4.9, 36, 0, 'Equipo clásico para desarrollo y amplitud del dorsal ancho mediante tracción vertical al pecho. Estructura sólida y suave desplazamiento entre placas.', 'Sistema de polea alta con cable de acero revestido', 'Asiento con rodillos ajustables para fijación de muslos', 'Torre de placas con selección rápida de resistencia', 'assets/img/products/polea-dorsalera-simple-1.jpg', 'assets/img/products/polea-dorsalera-simple-2.jpg', 'assets/img/products/polea-dorsalera-simple-3.jpg', 'assets/img/products/polea-dorsalera-simple-4.jpg'),
(31, 'HF-POL-02', 'Polea Remo Bajo', 2450.00, 5, 'Selectorizada y Poleas', 'Torre Simple', 4.9, 33, 0, 'Desarrolla la fuerza y densidad de la espalda mediante tracción horizontal sentado, promoviendo la retracción escapular y fortalecimiento de dorsales y romboides.', 'Sistema de poleas y cables de resistencia fluida', 'Asiento largo y apoyapiés antideslizante angulado', 'Compatible con diferentes manijas y barras de tracción', 'assets/img/products/polea-remo-bajo-1.jpg', 'assets/img/products/polea-remo-bajo-2.jpg', 'assets/img/products/polea-remo-bajo-3.jpg', 'assets/img/products/polea-remo-bajo-4.jpg'),
(32, 'HF-POL-03', 'Peck Fly', 2650.00, 4, 'Selectorizada y Poleas', 'Torre Dual', 5.0, 38, 1, 'Máquina selectorizada para aducción horizontal de brazos, aislando los pectorales con tensión continua desde la apertura máxima hasta la contracción central.', 'Tensión continua en todo el rango de movimiento', 'Fácil ajuste y progresión carga a carga', 'Mayor seguridad y menor fatiga articular', 'assets/img/products/peck-fly-1.jpg', 'assets/img/products/peck-fly-2.jpg', 'assets/img/products/peck-fly-3.jpg', 'assets/img/products/peck-fly-4.jpg'),
(33, 'HF-POL-04', 'Polea Doble Enfrentada', 3600.00, 3, 'Selectorizada y Poleas', 'Crossover', 5.0, 54, 1, 'Estación crossover completa que combina ejercicios de fuerza, funcionales y coordinación con amplio abanico de ejercicios bilaterales y unilaterales.', 'Dos torres de placas con poleas regulables en altura', 'Barra central para dominadas multiagarre', 'Máxima libertad de movimiento tridimensional', 'assets/img/products/polea-doble-enfrentada-1.jpg', 'assets/img/products/polea-doble-enfrentada-2.jpg', 'assets/img/products/polea-doble-enfrentada-3.jpg', 'assets/img/products/polea-doble-enfrentada-4.jpg'),
(34, 'HF-POL-05', 'Polea Doble de Arrime', 3400.00, 3, 'Selectorizada y Poleas', 'Estación Doble', 4.9, 29, 0, 'Ofrece la máxima versatilidad de tracción en un espacio reducido. Diseñada para ejercicios funcionales, trabajo de espalda, brazos y hombros con suavidad biomecánica.', 'Estructura robusta de doble columna compacta', 'Movimiento de tracción y arrime regulable en altura', 'Diferentes niveles de carga en torres independientes', 'assets/img/products/polea-doble-de-arrime-1.jpg', 'assets/img/products/polea-doble-de-arrime-2.jpg', 'assets/img/products/polea-doble-de-arrime-3.jpg', 'assets/img/products/polea-doble-de-arrime-4.jpg'),
(35, 'HF-POL-06', 'Polea Simple', 2200.00, 6, 'Selectorizada y Poleas', 'Torre Regulable', 4.8, 27, 0, 'Poder, precisión y fluidez en una sola máquina compacta. Permite entrenar desde patadas de glúteos y curls de bíceps hasta rotaciones de core y jalones de tríceps.', 'Carro de poleas ajustable en múltiples alturas', 'Torre de pesas integrada con carenado protector', 'Agarres intercambiables para entrenamiento integral', 'assets/img/products/polea-simple-1.jpg', 'assets/img/products/polea-simple-2.jpg', 'assets/img/products/polea-simple-3.jpg', 'assets/img/products/polea-simple-4.jpg'),
(36, 'HF-RCK-01', 'Rack Olímpico Sentadillas', 1950.00, 5, 'Racks y Estaciones', 'Estructura Libre', 4.9, 31, 0, 'Proporciona un punto de apoyo seguro para sentadillas y empujes con barra libre. Incluye brazos de seguridad que minimizan riesgos durante levantamientos pesados.', 'Capacidad para soportar cargas pesadas de barra olímpica', 'Estructura de acero reforzado de alta resistencia', 'Soportes y brazos de seguridad regulables en altura', 'assets/img/products/rack-olimpico-sentadillas-1.jpg', 'assets/img/products/rack-olimpico-sentadillas-2.jpg', 'assets/img/products/rack-olimpico-sentadillas-3.jpg', 'assets/img/products/rack-olimpico-sentadillas-4.jpg'),
(37, 'HF-RCK-02', 'Multifuerza Smith', 2850.00, 4, 'Racks y Estaciones', 'Barra Guiada', 5.0, 49, 1, 'Estación completa con barra guiada y ganchos de bloqueo a diferentes alturas. Permite entrenar sentadillas, presses y zancadas con estabilidad absoluta sin spotter.', 'Sistema de rieles lineales para máxima estabilidad', 'Estructura robusta y duradera con trabas de seguridad', 'Ideal para todo tipo de ejercicios guiados de cuerpo completo', 'assets/img/products/multifuerza-smith-1.jpg', 'assets/img/products/multifuerza-smith-2.jpg', 'assets/img/products/multifuerza-smith-3.jpg', 'assets/img/products/multifuerza-smith-4.jpg'),
(38, 'HF-RCK-03', 'Multi Press Smith', 3100.00, 3, 'Racks y Estaciones', 'Guiada Especial', 4.9, 26, 0, 'Diseño con ángulo de riel optimizado para movimientos de empuje en banco plano, inclinado y militar, ofreciendo máxima seguridad y control biomecánico.', 'Barra guiada estabilizada con inclinación biomecánica', 'Banco integrado multiangular de alta firmeza', 'Entrenamiento con barra guiada para pecho y hombros', 'assets/img/products/multi-press-smith-1.jpg', 'assets/img/products/multi-press-smith-2.jpg', 'assets/img/products/multi-press-smith-3.jpg', 'assets/img/products/multi-press-smith-4.jpg'),
(39, 'HF-RCK-04', 'Multi Remo Smith', 2950.00, 4, 'Racks y Estaciones', 'Guiada Especial', 5.0, 34, 1, 'Aísla la musculatura de la espalda liberando la tensión lumbar gracias a su apoyo pectoral. Sus agarres rotativos de 360° permiten variar el ángulo de tracción con precisión.', 'Agarres 360° multiajustables para variados ángulos de tiro', 'Apoyo pectoral regulable con ajuste telescópico numerado', 'Tapizado premium resistente de alta durabilidad', 'assets/img/products/multi-remo-smith-1.jpg', 'assets/img/products/multi-remo-smith-2.jpg', 'assets/img/products/multi-remo-smith-3.jpg', 'assets/img/products/multi-remo-smith-4.jpg'),
(40, 'HF-RCK-05', 'Rack Olímpico Hip Thrust', 1550.00, 7, 'Racks y Estaciones', 'Estación Específica', 4.9, 37, 1, 'Facilita la postura correcta y la carga progresiva en ejercicios de hip thrust sin necesidad de improvisar bancos convencionales, optimizando la hipertrofia de glúteos.', 'Diseño especializado para ejecución de Hip Thrust', 'Superficie de apoyo lumbar acolchada y estable', 'Soportes laterales para barra y compatibilidad con bandas', 'assets/img/products/rack-olimpico-hip-thrust-1.jpg', 'assets/img/products/rack-olimpico-hip-thrust-2.jpg', 'assets/img/products/rack-olimpico-hip-thrust-3.jpg', 'assets/img/products/rack-olimpico-hip-thrust-4.jpg'),
(41, 'HF-RCK-06', 'Rack de Fondos y Psoas', 1450.00, 8, 'Racks y Estaciones', 'Torre Corporal', 4.8, 23, 0, 'Combina estación de fondos con estación de elevación de piernas para abdomen y psoas ilíaco utilizando el propio peso corporal o lastre adicional.', 'Respaldo y coderas ergonómicas de alta densidad', 'Barras paralelas robustas para fondos de tríceps y pecho', 'Diseño resistente ideal para entrenamiento intensivo', 'assets/img/products/rack-de-fondos-y-psoas-1.jpg', 'assets/img/products/rack-de-fondos-y-psoas-2.jpg', 'assets/img/products/rack-de-fondos-y-psoas-3.jpg', 'assets/img/products/rack-de-fondos-y-psoas-4.jpg'),
(42, 'HF-RCK-07', 'Nórdicos Asistida Regulable', 2350.00, 4, 'Racks y Estaciones', 'Biomecánica', 5.0, 41, 1, 'Permite entrenar el curl nórdico con asistencia progresiva, adaptándose a cualquier nivel de usuario para construir fuerza excéntrica y salud articular.', 'Aumenta la fuerza excéntrica de los isquiotibiales', 'Sistema de asistencia contrapesada regulable', 'Favorece el control muscular y previene lesiones de rodilla', 'assets/img/products/nordicos-asistida-regulable-1.jpg', 'assets/img/products/nordicos-asistida-regulable-2.jpg', 'assets/img/products/nordicos-asistida-regulable-3.jpg', 'assets/img/products/nordicos-asistida-regulable-4.jpg'),
(43, 'HF-RCK-08', 'Búlgara Asistida Carretilla', 2550.00, 4, 'Racks y Estaciones', 'Biomecánica', 4.9, 35, 0, 'Permite realizar sentadillas búlgaras unilaterales reduciendo los desequilibrios y concentrando el trabajo neuromuscular en cuádriceps y glúteos.', 'Sistema de apoyo y desplazamiento guiado para split squats', 'Estructura robusta con soportes de carga a discos', 'Mayor estabilidad y equilibrio en sentadillas búlgaras', 'assets/img/products/bulgara-asistida-carretilla-1.jpg', 'assets/img/products/bulgara-asistida-carretilla-2.jpg', 'assets/img/products/bulgara-asistida-carretilla-3.jpg', 'assets/img/products/bulgara-asistida-carretilla-4.jpg'),
(44, 'HF-RCK-09', 'Banco Sissy', 1100.00, 9, 'Racks y Estaciones', 'Estación Libre', 4.8, 28, 0, 'Aísla de manera contundente los cuádriceps mediante sentadilla sissy con bloqueo anatómico de pies y piernas, ocupando un espacio mínimo en sala.', 'Soportes acolchados específicos para pantorrillas y empeines', 'Estructura de acero reforzado con base antideslizante', 'Control y estabilidad en flexión y extensión de rodillas', 'assets/img/products/banco-sissy-1.jpg', 'assets/img/products/banco-sissy-2.jpg', 'assets/img/products/banco-sissy-3.jpg', 'assets/img/products/banco-sissy-4.jpg'),
(45, 'HF-RCK-10', 'Rack Búlgara', 890.00, 11, 'Racks y Estaciones', 'Accesorios Soporte', 4.7, 18, 0, 'Punto de apoyo especializado para sentadilla búlgara y zancadas unilaterales. Su rodillo acolchado se adapta al empeine permitiendo un movimiento fluido.', 'Rodillo giratorio acolchado de alta densidad y altura regulable', 'Mayor comodidad y seguridad para la pierna retrasada', 'Estructura compacta y ultra resistente para uso rudo', 'assets/img/products/rack-bulgara-1.jpg', 'assets/img/products/rack-bulgara-2.jpg', 'assets/img/products/rack-bulgara-3.jpg', '')
ON DUPLICATE KEY UPDATE `name`=VALUES(`name`), `price`=VALUES(`price`), `stock`=VALUES(`stock`), `category`=VALUES(`category`), `subcategory`=VALUES(`subcategory`), `image`=VALUES(`image`), `image_2`=VALUES(`image_2`), `image_3`=VALUES(`image_3`), `image_4`=VALUES(`image_4`);

CREATE TABLE IF NOT EXISTS `pos_sales` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `order_id` INT NOT NULL DEFAULT 0,
  `client_id` INT NOT NULL DEFAULT 0,
  `client_name` VARCHAR(150) NOT NULL DEFAULT 'Consumidor Final',
  `client_email` VARCHAR(150) DEFAULT '',
  `product_id` INT NOT NULL DEFAULT 0,
  `concept` VARCHAR(200) NOT NULL,
  `quantity` INT NOT NULL DEFAULT 1,
  `payment_method` VARCHAR(60) NOT NULL DEFAULT 'Efectivo',
  `gross_amount` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `discount_amount` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `voucher_code` VARCHAR(60) DEFAULT '',
  `net_amount` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `receipt_number` VARCHAR(100) DEFAULT '',
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
