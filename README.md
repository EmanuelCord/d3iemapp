# D3IEM Soluciones — Constructora y Ferretería PWA + Punto de Venta

Aplicación web progresiva (PWA) en **PHP 8 + Supabase (PostgreSQL) / SQLite / MySQL** para gestión de catálogo, clientes, pedidos, stock, mensajería y **Punto de Venta (POS)** de **D3IEM Soluciones** (constructora y ferretería).

- **Repositorio GitHub:** `https://github.com/EmanuelCord/d3iemapp.git`
- **Catálogo / App en Vercel:** `https://catalogo-deiem.vercel.app/`

---

## 1. Identidad Visual

| Elemento | Valor / Archivo |
| --- | --- |
| **Rojo principal** | `#B7131E` (hover `#960F18`) |
| **Gris claro** | `#9B9B9B` |
| **Gris oscuro** | `#565656` |
| **Logo en Login / Registro / Recuperar** | `logo/logo-blanco.svg` |
| **Logo en Dashboard / Sidebar / Topbar** | `logo/logo-color.svg` |

---

## 2. Requisitos para trabajar en otra PC

- **Git** instalado.
- **PHP 8.1+** (probado en PHP 8.3) con las extensiones habilitadas:
  - `pdo_sqlite` y `sqlite3` (base de datos local automática sin necesidad de configurar servidor)
  - `mbstring`
  - `openssl`
  - *(Opcional)* `pdo_pgsql` / `pgsql` si conectas a Supabase desde tu PC
  - *(Opcional)* `pdo_mysql` si se va a conectar a un servidor MySQL/MariaDB.

---

## 3. Cómo clonar y levantar en local

1. **Clonar el repositorio:**
   ```bash
   git clone https://github.com/EmanuelCord/d3iemapp.git
   cd d3iemapp
   ```

2. **Iniciar el servidor local de PHP:**
   ```bash
   php -S 127.0.0.1:8090
   ```
   *(En Windows, si usas PHP portátil, apunta al ejecutable correspondiente, por ejemplo `C:\ruta\a\php.exe -S 127.0.0.1:8090`.)*

3. **Abrir en el navegador:**
   - **Catálogo público:** `http://127.0.0.1:8090/catalogo.php`
   - **Login Administrador / Cliente:** `http://127.0.0.1:8090/login.php`
   - **Punto de venta:** `http://127.0.0.1:8090/punto_venta.php`

> En entornos locales (`localhost` / `127.0.0.1`), `includes/db.php` y `app/Config/database.php` usan automáticamente SQLite en `data/d3iem.sqlite`. El archivo `data/d3iem.sqlite` ya viene incluido y pre-sembrado en el repositorio.

---

## 4. Credenciales y datos iniciales de prueba

### Usuarios Administradores
| Usuario | Contraseña | Rol |
| --- | --- | --- |
| `D3IEM` | `@D3iem2027` | Admin |
| `Reaccion` | `@Reac4321` | Master Admin |

### Clientes precargados (para probar Punto de Venta)
- `Emanuel Cordova` (`emanuel.cordova@d3iem.com`, CUIT `20-34567890-1`)
- `Marina López` (`marina.lopez@d3iem.com`, CUIT `27-31894512-4`)
- `Roberto Gómez` (`roberto.gomez@d3iem.com`, CUIT `20-29112233-9`)

### Vouchers soportados en Punto de Venta (`punto_venta.php`)
- `D3-10` → 10% de descuento
- `D3-15` → 15% de descuento
- `D3-20` → 20% de descuento
- `D3-5000` → $5.000 de descuento fijo
- También admite porcentaje directo (`15%`) o monto fijo (`$2500`).

---

## 5. Estructura principal del proyecto

```text
├── api/
│   └── index.php                 # Front-controller router para Vercel PHP
├── app/
│   ├── bootstrap.php             # Sesión segura OWASP, CSRF y helpers globales
│   ├── Config/database.php       # Conexión PDO (SQLite local/Vercel o MySQL)
│   └── Security/                 # Firewall WAF, RateLimiter y Sanitizer
├── assets/
│   ├── css/estilos.css           # Estilos fuente (bimodal iOS/Android + D3IEM + POS)
│   ├── css/estilos.min.css       # CSS minificado (el que cargan las vistas)
│   ├── js/app.js                 # Lógica frontend
│   ├── js/app.min.js             # JS cargado por el footer
│   └── img/products/             # Imágenes de productos de constructora y ferretería
├── data/
│   ├── d3iem.sqlite              # Base de datos SQLite local/inicial
│   └── ratelimit/                # Control de intentos de login/registro
├── includes/
│   ├── auth.php                  # Autenticación, roles y validación de imágenes
│   ├── catalog_products.json     # Catálogo base (22 productos/servicios D3-*)
│   ├── db.php                    # Esquema, migraciones, filtros y sembrado inicial
│   ├── header.php / footer.php   # Layout maestro + PWA
│   ├── sidebar.php / topbar.php  # Navegación lateral y superior
│   └── recovery_service.php      # Recuperación de cuenta (Email / WhatsApp)
├── logo/
│   ├── logo-blanco.svg           # Logo para Login/Registro/Recuperar
│   └── logo-color.svg            # Logo para Dashboard y Catálogo
├── views/                        # Espejo sincronizado de includes/
├── punto_venta.php               # Módulo Punto de venta (portado de Fullness)
├── catalogo.php                  # Catálogo público / vista cliente
├── productos.php                 # Gestión CRUD de productos
├── categorias.php                # Gestión de categorías y subcategorías
├── clientes.php                  # Gestión de clientes
├── pedidos.php                   # Gestión y detalle de pedidos/comprobantes
├── seguimiento_pedidos.php       # Seguimiento de pedidos para clientes
├── stock.php                     # Inventario rápido
├── mensajes.php                  # Mensajería interna cliente/soporte
├── configuracion.php             # Perfil, cuenta, notificaciones y seguridad
├── vercel.json                   # Configuración de despliegue en Vercel
└── .gitignore
```

---

## 6. Notas importantes para desarrollar

1. **CSS y JS minificados:**
   - `includes/header.php` carga `assets/css/estilos.min.css` y `includes/footer.php` carga `assets/js/app.min.js`.
   - Si editas `assets/css/estilos.css` o `assets/js/app.js`, recuerda actualizar también su versión `.min.*` para ver los cambios en el navegador.
2. **Codificación UTF-8 sin BOM:**
   - Guarda siempre los archivos `.php` en **UTF-8 sin BOM** (algunos editores o `Set-Content` en PowerShell 5.1 agregan BOM y provocan errores de `headers already sent` en redirecciones).
3. **Reiniciar la base de datos local desde cero:**
   - Detén el servidor PHP, borra `data/d3iem.sqlite` y los archivos `data/.schema_*.lock`, y vuelve a abrir la app. `init_schema_and_seed()` en `includes/db.php` recreará todas las tablas, usuarios, clientes, categorías y los 22 productos de `includes/catalog_products.json`.
4. **Sincronizar `includes/` y `views/`:**
   - Si modificas `includes/header.php`, `sidebar.php`, `topbar.php` o `footer.php`, mantén copiadas las mismas versiones en `views/`.

---

## 7. Despliegue en Vercel y Persistencia Total en Supabase

### 7.1. Base de Datos PostgreSQL (Supabase) — Todo guardado y persistente
La app soporta nativamente **Supabase PostgreSQL** (`pdo_pgsql` incluido en `vercel-php@0.7.3`) e incluye:
- Creación y migración automática de las 11 tablas (`users`, `products`, `clients`, `messages`, `orders`, `order_items`, `cart_items`, `categories`, `password_resets`, `pos_sales`, `sessions`) + sembrado inicial de usuarios y 22 productos si la BD está vacía.
- **Sesiones persistentes en BD (`sessions`)** cuando corre en Vercel, para que el login y el carrito no se cierren entre instancias serverless.
- Script SQL opcional en `database/supabase_schema.sql` por si deseas crear las tablas manualmente desde el **SQL Editor** de Supabase.

#### Pasos para configurar Supabase + Vercel:
1. **Crear proyecto en Supabase** (`https://supabase.com/dashboard` → *New project*) y guardar tu contraseña de base de datos.
2. **Copiar la URL del Pooler (MUY IMPORTANTE para Vercel):**
   - Arriba en Supabase haz clic en el botón **Connect** → pestaña **Connection String** → **Method: Session pooler** (puerto `5432`) o **Transaction pooler** (puerto `6543`).
   - Copia el URI que luce así:
     `postgresql://postgres.xxxxxxxxxxxx:[TU_PASSWORD]@aws-0-sa-east-1.pooler.supabase.com:5432/postgres`
   - *(No uses `db.xxxx.supabase.co:5432` porque esa dirección directa usa IPv6 y Vercel se conecta por IPv4.)*
   - Reemplaza `[TU_PASSWORD]` por tu contraseña real de PostgreSQL (si tiene caracteres especiales como `@`, `#`, `$`, codifícalos en URL).
3. **Configurar variables en Vercel:**
   - Entra a tu proyecto en Vercel → **Settings** → **Environment Variables** y agrega para *Production / Preview / Development*:
     ```env
     DATABASE_URL=postgresql://postgres.xxxxxxxxxxxx:TU_PASSWORD@aws-0-sa-east-1.pooler.supabase.com:5432/postgres
     ```
     *(También acepta `SUPABASE_DB_URL` o `POSTGRES_URL`.)*
4. *(Recomendado para que las fotos nuevas de productos y avatares también persistan)* **Configurar Supabase Storage:**
   - En Supabase → **Storage** → **New bucket** → nombre `d3iem-media` → marca **Public bucket** → *Create bucket*.
   - Ve a **Project Settings** → **API Keys** (o *API*) y copia el **Project URL** (`https://xxxx.supabase.co`) y la **service_role** key (secreta, solo para el servidor PHP en Vercel).
   - Agrega en Vercel → **Environment Variables**:
     ```env
     SUPABASE_URL=https://xxxxxxxxxxxx.supabase.co
     SUPABASE_SERVICE_ROLE_KEY=tu_service_role_key_secreta
     SUPABASE_STORAGE_BUCKET=d3iem-media
     ```
5. **Redesplegar en Vercel:**
   - Ve a **Deployments** → menú `...` del último deploy → **Redeploy** (o haz `git push`).
   - Abre `https://catalogo-deiem.vercel.app/`: en la primera visita se crearán todas las tablas y datos iniciales directamente en tu base de datos de Supabase.

### 7.2. Otras opciones (SQLite local / MySQL)
- **Local (`127.0.0.1` / `localhost`):** Si no defines `DATABASE_URL`, usa automáticamente `data/d3iem.sqlite`.
- **MySQL / MariaDB (Hostinger u otro):** Define `D3IEM_DB_DRIVER=mysql`, `D3IEM_DB_HOST`, `D3IEM_DB_NAME`, `D3IEM_DB_USER`, `D3IEM_DB_PASS` en variables de entorno o `data/.env.php`.
- *(Nota sobre Netlify: no ejecuta PHP en producción de forma nativa; usa Vercel o un hosting PHP tradicional.)*

---

## 8. Flujo Git entre PCs

Antes de empezar a trabajar en una PC:
```bash
git pull origin main
```

Después de hacer cambios:
```bash
git status
git add .
git commit -m "Descripción de los cambios"
git push origin main
```
