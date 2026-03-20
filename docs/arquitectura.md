# Arquitectura Itinerix

## Visión general

Itinerix es un SaaS multi-tenant construido sobre WordPress. Cada "tenant" es una agencia de viajes con sus propios usuarios, cotizaciones, saldo y branding.

---

## Capas del sistema

```
┌─────────────────────────────────────────┐
│  Super Admin (WordPress administrator)  │  Gestiona agencias, precios, términos
├─────────────────────────────────────────┤
│  Admin de Agencia  (rol: itinerix_admin) │  Gestiona usuarios de su agencia
├─────────────────────────────────────────┤
│  Asesor            (rol: itinerix_asesor)│  Genera cotizaciones
├─────────────────────────────────────────┤
│  Freelancer    (rol: itinerix_freelancer)│  Trabaja sin agencia
└─────────────────────────────────────────┘
```

---

## Estructura de plugins

### `itinerix-cotizador-saas` (plugin principal)
```
itinerix-cotizador-saas/
├── itinerix-cotizador-saas.php    # Entry point, hooks de activación
├── includes/
│   ├── class-database.php         # Creación y migración de tablas
│   ├── class-roles.php            # Roles WordPress unificados
│   ├── class-auth.php             # Permisos y acceso
│   ├── class-saldo.php            # Gestión de créditos
│   ├── class-usuarios-agencia.php # CRUD de usuarios por agencia
│   ├── class-asesor-profile.php   # Perfil del asesor
│   ├── class-multilang.php        # Sistema de traducciones
│   └── class-api.php              # Endpoints REST (WP REST API)
├── admin/
│   ├── class-admin.php            # Panel super admin
│   ├── css/admin.css
│   ├── js/admin.js
│   └── views/
│       ├── agencias-list.php
│       ├── agencia-form.php
│       ├── agencia-usuarios.php
│       ├── agencia-transacciones.php
│       ├── agencia-recarga.php
│       ├── configuracion-global.php
│       ├── configuracion-precios.php  ← FALTABA, pendiente crear
│       └── solicitudes-recarga.php
├── agencia/
│   ├── class-agencia-dashboard.php
│   └── views/
│       ├── configuracion.php
│       ├── solicitar-recarga.php
│       ├── usuarios-agencia.php
│       └── usuario-editar.php
└── public/
    └── shortcodes/
        └── cotizador.php
```

### `itinerix-registro` (plugin secundario)
```
itinerix-registro/
└── itinerix-registro.php          # Registro, onboarding, aprobación
```

---

## Sistema de roles (unificado)

| Rol WordPress       | Rol BD (col. `rol`)  | Puede hacer                         |
|---------------------|----------------------|-------------------------------------|
| `administrator`     | —                    | Todo                                |
| `itinerix_admin`    | `admin`              | Gestionar agencia + cotizar         |
| `itinerix_asesor`   | `asesor`             | Solo cotizar                        |
| `itinerix_freelancer`| —                   | Cotizar sin agencia                 |

**Regla:** Los permisos del cotizador siempre se verifican contra la columna `rol` en BD.  
El rol de WordPress se usa solo para redirigir y mostrar/ocultar el wp-admin.

---

## Flujo de una cotización

```
1. Asesor llena el cotizador (HTML/JS)
2. JS llama POST /wp-json/itinerix/v1/cotizaciones
3. class-api.php verifica saldo → llama Itinerix_Saldo::descontar_saldo()
4. Se guarda en wp_itinerix_cotizaciones con datos_completos (JSON)
5. Se registra débito en wp_itinerix_transacciones
6. JS recibe respuesta → genera PDF en el cliente
```

---

## Base de datos

Ver `database/schema.sql` para la estructura completa.

Tablas principales:
- `wp_itinerix_agencias` — tenants (33 columnas)
- `wp_itinerix_usuarios_agencia` — relación usuario ↔ agencia
- `wp_itinerix_cotizaciones` — cotizaciones guardadas (JSON)
- `wp_itinerix_transacciones` — débitos y recargas
- `wp_itinerix_solicitudes_recarga` — solicitudes de recarga manuales
- `wp_itinerix_ediciones_terminos` — auditoría de cambios legales
- `wp_itinerix_idiomas` — es / en / pt
- `wp_itinerix_traducciones` — textos traducibles

---

## Pendientes prioritarios

- [ ] `class-api.php` — endpoints REST para guardar cotizaciones
- [ ] `configuracion-precios.php` — vista faltante referenciada en class-admin
- [ ] `class-multilang.php` — implementar sistema de traducciones
- [ ] Conectar branding de agencia al cotizador (shortcode)
- [ ] Deploy automático GitHub Actions → Hostinger
