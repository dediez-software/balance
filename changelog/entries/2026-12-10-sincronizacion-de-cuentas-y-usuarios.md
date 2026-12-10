---
title: "Cuentas y usuarios gestionados desde el ERP"
date: "2026-12-10 14:09"
category: security
summary: "En las plataformas conectadas al ERP, las cuentas, sus usuarios y sus permisos se gestionan en un solo sitio y llegan automáticamente."
plan: 2026-12-10-sincronizacion-de-cuentas-y-usuarios
manual: sincronizacion-de-cuentas-y-usuarios.pdf
techManual: sincronizacion-de-cuentas-y-usuarios.tech.md
published: true
---

## Qué cambia

Una plataforma conectada al ERP recibe de él las cuentas y sus usuarios. Lo que allí se crea, cambia o retira se actualiza aquí, y esos datos dejan de poder cambiarse a mano:

- **Cuentas:** no se registran ni se eliminan, y «Nombre», «Activa», «Tipo de cuenta» y «Consultora» aparecen desactivados.
- **Usuarios con cuenta:** no se registran ni se eliminan, y sus roles gestionados en el ERP, como Propietario y Administrador, no se pueden dar ni quitar aquí.

## A quién afecta

A administradores y propietarios. El bloqueo se aplica también a los super administradores. Si tu plataforma no está conectada al ERP, todo funciona como siempre; lo reconocerás porque no verás avisos que mencionen el ERP.

## Dónde se ve

En «Administración → Organización → Cuentas» y «Usuarios»; los propietarios, en «Administración → Usuarios». Las pantallas afectadas muestran un aviso informativo.

## Qué sigue en la plataforma

El permiso de tokens de API de la cuenta, los usuarios sin cuenta (administradores) y, para cada usuario, la contraseña, la imagen, el idioma, el segundo factor y sus tokens de API.

## Qué conviene saber

- Una cuenta que pierde el acceso en el ERP no se borra: queda inactiva y sus usuarios no pueden entrar.
- Un usuario que pierde el acceso deja de aparecer. Si se le vuelve a dar, se recupera.
- Cada usuario nuevo recibe el correo de bienvenida, sin contraseña; puede crearla con «Generar nueva contraseña».
- Las acciones masivas de usuarios siguen visibles, pero fallan con un aviso en las operaciones bloqueadas.
- Si el correo ya pertenece a un usuario de otra cuenta, ese usuario no se modifica.
