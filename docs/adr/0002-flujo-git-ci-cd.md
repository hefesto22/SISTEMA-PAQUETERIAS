# ADR-0002 — Flujo de Git, CI y despliegues

**Estado:** Aceptado (CD pendiente de servidor)
**Fecha:** 2026-12-20
**Decididores:** Mauricio Cruz

## Contexto

Sistema de paquetería construido sobre la plantilla Grupo Olympo (Laravel 13, Filament v5, PHP 8.5). Un desarrollador
principal hoy, con posibilidad de sumar más. Necesitamos historial limpio,
despliegues repetibles y que nada llegue a producción sin pasar la puerta de calidad.

## Decisión

### Ramas

| Rama | Para qué | Despliega a |
|---|---|---|
| `main` | Lo que está en producción. Solo entra por PR desde `develop` (o `hotfix/*`). | Producción |
| `develop` | Integración diaria. Lo que el cliente prueba. | Pruebas |
| `feat/*`, `fix/*` | Un cambio concreto. Sale de `develop` y vuelve por PR. | — |
| `hotfix/*` | Arreglo urgente. Sale de `main`, vuelve a `main` y a `develop`. | — |

### Commits

Conventional Commits en español: `feat:`, `fix:`, `refactor:`, `build:`, `ci:`,
`docs:`, `test:`, `chore:`. Ejemplo: `feat(envios): registrar paquete con guía`.

### Versiones

SemVer con tags en `main`: cada paso a producción lleva un tag `vX.Y.Z` y su
GitHub Release con las notas. `0.x` mientras el sistema no esté en manos del cliente.

### CI (`.github/workflows/ci.yml`)

Corre en cada push y PR hacia `main` o `develop`, con PHP 8.5, PostgreSQL 16 y Redis 7:
`composer audit` → build de Vite → Pint (`--test`) → PHPStan nivel 7 → migraciones → Pest.
Un PR no se fusiona si el CI está en rojo.

### Dependencias

Dependabot abre PRs semanales contra `develop` (Composer, npm) y mensuales
(GitHub Actions). Menores y parches agrupados; mayores por separado.

### `plantilla` como remoto

El repo de la plantilla queda como remoto `plantilla`. Mejoras de la plantilla se
traen con `git fetch plantilla` y `git merge plantilla/main` en una rama `chore/*`.

### Infraestructura local propia

Este sistema es independiente de los demás proyectos Olympo: no comparte contenedores,
bases ni Redis con ningún otro. `docker compose up -d` levanta su Postgres (puerto 5437)
y su Redis (puerto 6387) con volúmenes propios; PHP 8.5 está aislado solo para este sitio
con `herd isolate 8.5`.

### CD (pendiente)

Deployer disparado por GitHub Actions, sin downtime: push a `develop` → pruebas,
push a `main` → producción. Falta definir servidor, dominios y rutas.

## Consecuencias

- Producción siempre corresponde a un tag; volver atrás es redesplegar el tag anterior.
- El CI es la fuente de verdad: si pasa en local pero no en CI, no se fusiona.
