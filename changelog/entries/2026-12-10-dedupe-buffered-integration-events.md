---
title: "Avisos repetidos entre plataformas"
date: "2026-12-10 13:01"
category: improvement
summary: "La plataforma deja de enviar varias veces seguidas la misma información a las plataformas conectadas, que reciben menos avisos y quedan igual de actualizadas."
plan: 2026-12-10-dedupe-buffered-integration-events
manual: dedupe-buffered-integration-events.pdf
techManual: dedupe-buffered-integration-events.tech.md
published: true
---

## Qué cambia

Una sola operación puede provocar varios cambios internos sobre un mismo dato, y cada uno generaba un aviso a las plataformas conectadas con exactamente la misma información. Ahora sale uno solo. La plataforma que lo recibe queda igual que antes, con menos avisos que procesar.

## A quién afecta y dónde se ve

Funciona de forma automática: no hay pantallas, menús, botones ni ajustes nuevos. Solo tiene efecto allí donde el intercambio de información entre plataformas esté activado. Propietarios y usuarios no notan ningún cambio en su forma de trabajar.

## Cuándo se omite un aviso

Dentro de una misma operación, un aviso se omite solo si es idéntico al último pendiente sobre ese mismo dato:

- Si el mismo dato genera dos veces seguidas la misma información, se envía un solo aviso.
- Si un dato pasa por un valor, cambia a otro y vuelve al primero, se envían los tres avisos, en ese orden.
- Si dos datos distintos tienen la misma información, se envía un aviso por cada uno.
- Los avisos que no se refieren a un dato concreto, como una prueba de conexión, se envían todos.

## Qué conviene saber

- **El resultado final no cambia.** Nunca se omite un aviso que aporte un valor distinto al último pendiente.
- **Cada operación cuenta por separado.** Si repites una acción más tarde, su aviso se vuelve a enviar aunque la información sea la misma.
- **No se revisa lo ya enviado.** La comparación se hace solo con los avisos que todavía se están preparando en la operación en curso.
- **Notificaciones y correos.** No cambian: la mejora afecta únicamente a la información que las plataformas se envían entre sí.
