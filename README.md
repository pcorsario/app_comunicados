# App Comunicados — Generador de Comunicados Académicos (ITS Japón)

Aplicación web para generar los **comunicados oficiales de inicio de módulos** del Instituto Superior Universitario Japón. Permite administrar el catálogo de módulos/asignaturas, personalizar el diseño del comunicado y exportarlo como imagen PNG lista para publicar.

El backend está construido con **FastAPI** y **SQLite**, y sirve un frontend HTML/JS (Tailwind) con editor visual y previsualización en vivo.

## Características

- **Catálogo de módulos** precargado con 46 registros del periodo `2026_2` y persistido en SQLite.
- **CRUD de módulos**: crear, editar, eliminar y reordenar módulos (mes, carrera, nivel, asignatura, docente, fechas, clases, cronograma, horario, habilitado).
- **Dos modos de comunicado**:
  - **Modo Genérico**: un comunicado por nivel/carrera con varios módulos.
  - **Modo Individual**: comunicado enfocado en un módulo/profesor específico.
- **Previsualización en vivo** del poster con tipografía y paleta institucional.
- **Exportación a PNG** del comunicado y **exportación/importación de respaldo completo en JSON**.
- **Importación masiva desde matriz Excel (`.xlsx`)**.
- **Personalización visual**: logo institucional, tamaño del logo, imagen de personaje (genérico e individual), transformación de escala/posición, visibilidad del personaje y del horario, títulos y subtítulos.
- **Restauración del catálogo de fábrica** (46 módulos) y de los ajustes por defecto.
- **Persistencia local** con SQLite (modo WAL) y carga automática de datos iniciales (seed) en el primer arranque.
- **API REST** documentada automáticamente (Swagger/OpenAPI).

## Tecnologías

- Python 3.10+ (probado con 3.14)
- FastAPI + Uvicorn
- SQLite (biblioteca estándar `sqlite3`)
- Pydantic
- HTML + JavaScript + Tailwind CSS (frontend servido por FastAPI)

## Estructura del proyecto

```
app_comunicados/
├── app/
│   ├── main.py            # Aplicación FastAPI y endpoints
│   ├── database.py        # Conexión y esquema SQLite
│   ├── models.py          # Modelos Pydantic y serialización
│   ├── seed.py            # Carga del catálogo inicial
│   └── seed_modules.json  # 46 módulos de fábrica
├── static/                # Recursos estáticos (assets subidos)
├── uploads/               # Subidas de usuario
├── generador_de_comunicados_universitario_jap_n.html  # Frontend
├── comunicados.db         # Base de datos SQLite (se crea al iniciar)
├── requirements.txt
└── README.md
```

## Requisitos previos

- Python 3.10 o superior
- `pip` y `venv`
- (Opcional, para VPS) Nginx y `systemd`

## Instalación

```bash
# 1. Clonar el repositorio
git clone git@github.com:pcorsario/app_comunicados.git
cd app_comunicados

# 2. Crear y activar el entorno virtual
python3 -m venv .venv
source .venv/bin/activate        # En Windows: .venv\Scripts\activate

# 3. Instalar dependencias
pip install --upgrade pip
pip install -r requirements.txt
```

## Ejecución local

```bash
source .venv/bin/activate
uvicorn app.main:app --reload --host 127.0.0.1 --port 8000
```

Abre en el navegador:

- Aplicación: <http://127.0.0.1:8000/>
- Documentación de la API (Swagger): <http://127.0.0.1:8000/docs>
- Health check: <http://127.0.0.1:8000/api/health>

En el primer arranque se crea automáticamente `comunicados.db` y se cargan los 46 módulos de fábrica.

## Despliegue en un VPS con Linux (Ubuntu/Debian)

Las instrucciones asumen un servidor Ubuntu 22.04/24.04 con acceso `sudo` y un dominio o IP pública.

### 1. Preparar el sistema

```bash
sudo apt update && sudo apt upgrade -y
sudo apt install -y python3 python3-venv python3-pip nginx git
```

### 2. Crear usuario de servicio y ubicar el proyecto

```bash
sudo adduser --system --group --home /opt/app_comunicados comunicados
sudo -u comunicados git clone git@github.com:pcorsario/app_comunicados.git /opt/app_comunicados/app
cd /opt/app_comunicados/app
```

> Si el repositorio es privado, configura una clave SSH de despliegue para el usuario `comunicados` o clona como tu usuario y ajusta los permisos con `chown -R comunicados:comunicados /opt/app_comunicados`.

### 3. Instalar dependencias en el servidor

```bash
sudo -u comunicados python3 -m venv /opt/app_comunicados/venv
sudo -u comunicados /opt/app_comunicados/venv/bin/pip install --upgrade pip
sudo -u comunicados /opt/app_comunicados/venv/bin/pip install -r /opt/app_comunicados/app/requirements.txt
```

### 4. Probar el arranque manualmente

```bash
cd /opt/app_comunicados/app
sudo -u comunicados /opt/app_comunicados/venv/bin/uvicorn app.main:app --host 127.0.0.1 --port 8000
```

Verifica <http://TU_IP:8000/api/health> (o vía túnel) y luego detén con `Ctrl+C`.

### 5. Crear servicio systemd

Crea el archivo `/etc/systemd/system/comunicados.service`:

```ini
[Unit]
Description=App Comunicados (FastAPI)
After=network.target

[Service]
Type=simple
User=comunicados
Group=comunicados
WorkingDirectory=/opt/app_comunicados/app
ExecStart=/opt/app_comunicados/venv/bin/uvicorn app.main:app --host 127.0.0.1 --port 8000
Restart=always
RestartSec=3

[Install]
WantedBy=multi-user.target
```

Activa y arranca el servicio:

```bash
sudo systemctl daemon-reload
sudo systemctl enable --now comunicados
sudo systemctl status comunicados
```

Ver logs en tiempo real:

```bash
sudo journalctl -u comunicados -f
```

### 6. Configurar Nginx como proxy inverso

Crea `/etc/nginx/sites-available/comunicados`:

```nginx
server {
    listen 80;
    server_name tudominio.com www.tudominio.com;

    client_max_body_size 20M;

    location / {
        proxy_pass http://127.0.0.1:8000;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
    }
}
```

Activa el sitio y recarga Nginx:

```bash
sudo ln -s /etc/nginx/sites-available/comunicados /etc/nginx/sites-enabled/
sudo nginx -t
sudo systemctl reload nginx
```

### 7. Habilitar HTTPS (recomendado)

```bash
sudo apt install -y certbot python3-certbot-nginx
sudo certbot --nginx -d tudominio.com -d www.tudominio.com
```

Certbot configura la redirección a HTTPS y renueva el certificado automáticamente.

### 8. Actualizar la aplicación

```bash
cd /opt/app_comunicados/app
sudo -u comunicados git pull
sudo -u comunicados /opt/app_comunicados/venv/bin/pip install -r requirements.txt
sudo systemctl restart comunicados
```

> **Respaldos:** la base de datos es el archivo `comunicados.db` (junto con `comunicados.db-wal` y `comunicados.db-shm`). Cópialo periódicamente para respaldar el catálogo y los ajustes. También puedes usar **Exportar respaldo (.json)** desde la interfaz.

## API principal

| Método | Ruta | Descripción |
| --- | --- | --- |
| GET | `/api/health` | Estado del servicio |
| GET | `/api/state` | Estado completo (módulos + ajustes) |
| PUT | `/api/state` | Reemplaza todo el estado |
| POST | `/api/reset` | Restaura el catálogo de fábrica |
| GET | `/api/modules` | Lista de módulos |
| POST | `/api/modules` | Crea un módulo |
| PUT | `/api/modules/{id}` | Actualiza un módulo |
| DELETE | `/api/modules/{id}` | Elimina un módulo |
| POST | `/api/modules/bulk` | Importación masiva (Excel/JSON) |

## Licencia

Uso interno del Instituto Superior Universitario Japón.
