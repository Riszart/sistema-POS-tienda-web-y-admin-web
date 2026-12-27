# Guía de Despliegue: Vercel + Render + Aiven.io (y Desarrollo Local Seguro)

## 1. Subir tu Base de Datos Local (con los 3,000 productos) a Aiven.io

1. Crea un servicio **MySQL 8 (Free)** en [Aiven.io](https://aiven.io/) y descarga su certificado **`ca.pem`**.
2. En tu PC local (Ubuntu), exporta tu base de datos **sin** `CREATE DATABASE` / `USE` para importarla directo a `defaultdb` de Aiven:
```bash
/opt/lampp/bin/mysqldump -h 127.0.0.1 -u root --no-create-db --single-transaction --set-gtid-purged=OFF z3dgina_smartpos > backup_produccion.sql
```
3. Importa el archivo hacia Aiven usando tu host, puerto y clave de Aiven:
```bash
/opt/lampp/bin/mysql \
  -h TU_HOST.aivencloud.com -P TU_PUERTO -u avnadmin -p \
  --ssl-ca=ca.pem defaultdb < backup_produccion.sql
```

## 2. Desplegar Backend API y Admin/POS en Render

1. Sube tu repositorio Monorepo a GitHub (la rama `main` será Producción).
2. En Render: **New → Blueprint** y conecta tu repositorio (leerá `render.yaml` automáticamente), o créalos manualmente:
   * **Backend (`zedgina-api`):** Docker, `Root Directory: 1_backend-api`. Configura las variables de Aiven (`DB_HOST`, `DB_PORT`, `DB_DATABASE=defaultdb`, `DB_USERNAME`, `DB_PASSWORD`, `DB_SSL_MODE=REQUIRED`, y pega el contenido de `ca.pem` en `DB_SSL_CA_CONTENT` con `\n` en los saltos de línea).
   * **Admin POS (`zedgina-admin-pos`):** Static Site, `Root Directory: 2_frontend-admin-pos`, Build: `npm install && npm run build`, Publish: `dist`, variable `VITE_API_URL=https://TU-BACKEND.onrender.com/api/v1`.

## 3. Desplegar Tienda Web en Vercel

1. En Vercel: **Add New Project** → selecciona tu repositorio GitHub.
2. Configura:
   * **Root Directory:** `3_pagina-web-clientes`
   * **Framework Preset:** Vite
   * **Environment Variables:**
     * `VITE_API_URL=https://TU-BACKEND.onrender.com/api/v1`
     * `VITE_PUBLIC_URL=https://TU-TIENDA.vercel.app`
3. Vuelve a Render (`zedgina-api` → Environment) y actualiza `FRONTEND_WEB_URL`, `FRONTEND_POS_URL` y `CORS_ALLOWED_ORIGINS` con tus URLs definitivas `https://`.

## 4. Cómo seguir desarrollando en Local sin tocar Producción

Usa dos ramas en Git:
* **`main`:** Rama conectada a Vercel y Render (Producción).
* **`dev`:** Tu rama local de trabajo diario.

```bash
# Crear y cambiarte a la rama local de desarrollo
git checkout -b dev

# Trabaja y prueba todo en tu Ubuntu con ./iniciar.sh (tu .env local apunta a 127.0.0.1)
# Cuando un cambio esté probado y listo para salir a producción:
git add .
git commit -m "Mejora probada en local"
git checkout main
git merge dev
git push origin main   # Vercel y Render despliegan automáticamente
git checkout dev       # Regresas a tu rama local
```
