<!-- Normas de la wiki generadas por el ERP. No editar. -->

# Normas de la wiki

## Propósito

La wiki técnica reúne el conocimiento del equipo: cómo se instala y se mantiene cada cosa, procedimientos, seguridad, desarrollo y las particularidades de cada proyecto y cliente.

Este espacio es «Biohydra», de proyecto: documenta el proyecto «Biohydra».

## Ficheros

- Una página por fichero `.md`.
- Nombres en minúsculas, sin tildes y con guiones (`instalar-mercure.md`).
- Las subcarpetas son secciones libres.

## Frontmatter

Toda página empieza con un frontmatter YAML con `titulo`, `categoria` y `etiquetas`:

```yaml
---
titulo: Instalar Mercure en producción
categoria: servidores
etiquetas: [mercure, docker, produccion]
---
```

Valores admitidos de `categoria`:

- `plataforma`: Plataforma
- `desarrollo`: Desarrollo
- `servidores`: Servidores
- `seguridad`: Seguridad
- `mantenimiento`: Mantenimiento
- `procedimientos`: Procedimientos
- `proyecto`: Proyecto
- `otros`: Otros

## Cuerpo

- Una cabecera `#` igual al título, secciones `##` y bloques de código con su lenguaje.
- Nunca guardes secretos ni contraseñas: van a la bóveda del ERP.

## Imágenes

- `png`, `jpg`, `gif` o `webp` en una subcarpeta `img/` junto a la página, enlazadas con ruta relativa.
- No uses `svg`.

## Enlaces

Los enlaces entre páginas usan la ruta relativa al `.md`.

## Ficheros reservados

No toques `_normas.md` ni ningún fichero que empiece por `_`: los mantiene el ERP.

## Git

No hagas commits: se hacen desde el ERP.
