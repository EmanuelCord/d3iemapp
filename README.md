# D3IEM Soluciones — Constructora y Ferretería PWA + Punto de Venta

Aplicación web progresiva (PWA) en **PHP 8 + SQLite/MySQL** para gestión de catálogo, clientes, pedidos, stock, mensajería y **Punto de Venta (POS)** de **D3IEM Soluciones** (constructora y ferretería).

- **Repositorio GitHub:** `https://github.com/EmanuelCord/d3iemapp.git`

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
  - `pdo_sqlite` y `sqlite3` (base de datos local automática sin necesidad de MySQL)
  - `mbstring`
  - `openssl`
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

## 7. Despliegue en Vercel y Base de Datos en Producción

### Vercel (ya configurado)
- Entra a **https://vercel.com/new** (no uses `v0.app`, ya que `v0.app` solo previsualiza proyectos Node/Next con `package.json`).
- Importa el repositorio `EmanuelCord/d3iemapp`.
- Deja **Framework Preset** en **`Other`** y **Build Command / Output Directory** vacíos.
- Vercel usará `vercel.json` (`vercel-php@0.7.3`) y `api/index.php`.

> **Nota sobre SQLite en Vercel:** El sistema de archivos de Vercel es de solo lectura; cuando `VERCEL=1`, la app copia `data/d3iem.sqlite` a `/tmp/d3iem_data/d3iem.sqlite`. Esto sirve para pruebas y demos, pero `/tmp` es efímero entre reinicios de función.
>
> **Nota sobre Netlify:** Netlify no ejecuta PHP en producción de forma nativa (solo sitios estáticos y funciones JS/Node/Go). Para producción con PHP usa Vercel o un hosting PHP tradicional (Hostinger, AlwaysData, Railway/Render).

### Variables de entorno para MySQL en producción
Si deseas conectar MySQL/MariaDB persistente (Hostinger u otro proveedor), define estas variables de entorno (o en `data/.env.php` local, ignorado por Git):

```env
D3IEM_DB_DRIVER=mysql
D3IEM_DB_HOST=tu_host_mysql
D3IEM_DB_NAME=tu_base_de_datos
D3IEM_DB_USER=tu_usuario
D3IEM_DB_PASS=tu_password
```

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
