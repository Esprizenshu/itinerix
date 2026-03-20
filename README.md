# Itinerix — SaaS de Cotizaciones para Agencias de Viajes

> Plataforma multi-tenant para crear, gestionar y exportar cotizaciones de viaje.  
> Construida como plugin de WordPress con arquitectura SaaS.

---

## Estructura del repositorio

```
itinerix/
├── plugin/                        # Plugin principal WordPress
│   └── itinerix-cotizador-saas/
│       ├── itinerix-cotizador-saas.php   # Entry point
│       ├── includes/                      # Clases del core
│       ├── admin/                         # Panel super admin
│       ├── agencia/                       # Dashboard de agencia
│       └── public/                        # Shortcodes + cotizador
│
├── registro/                      # Plugin de registro y onboarding
│   └── itinerix-registro/
│       └── itinerix-registro.php
│
├── database/                      # Migraciones y scripts SQL
│   ├── schema.sql                 # Estructura completa actualizada
│   └── migrations/                # Cambios incrementales
│
├── docs/                          # Documentación técnica
│   ├── arquitectura.md
│   ├── roles.md
│   └── api.md
│
└── .github/
    └── workflows/
        └── deploy.yml             # Deploy automático a Hostinger
```

---

## Stack

- **Backend:** PHP 7.4+ / WordPress 6.x
- **Base de datos:** MariaDB 11 (Hostinger)
- **Frontend cotizador:** HTML + Vanilla JS (sin framework)
- **Deploy:** GitHub Actions → Hostinger vía FTP/SSH

---

## Flujo de trabajo

```
feature/xxx → develop → main → deploy automático
```

1. Crear rama `feature/nombre`
2. Desarrollar y probar en local con WP Local
3. PR a `develop`
4. Merge a `main` dispara deploy a producción

---

## Setup local

```bash
# 1. Clonar
git clone https://github.com/Esprizenshu/itinerix.git

# 2. Copiar el plugin a tu instalación local de WordPress
cp -r plugin/itinerix-cotizador-saas /ruta/wp-content/plugins/
cp -r registro/itinerix-registro /ruta/wp-content/plugins/

# 3. Activar plugins desde WP Admin
# 4. Las tablas se crean automáticamente al activar
```

---

## Variables de entorno requeridas (GitHub Secrets)

| Secret | Descripción |
|--------|-------------|
| `FTP_HOST` | Host FTP de Hostinger |
| `FTP_USER` | Usuario FTP |
| `FTP_PASS` | Contraseña FTP |
| `FTP_PATH` | Ruta destino en el servidor |

---

## Licencia

Propietaria — © 2026 Itinerix SAS
