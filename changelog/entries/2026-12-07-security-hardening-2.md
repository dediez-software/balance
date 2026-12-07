---
title: "Refuerzo de seguridad en usuarios, notificaciones y archivos"
date: "2026-12-07 15:08"
category: security
summary: "Los usuarios, las notificaciones, los archivos y las conexiones de aplicaciones externas quedan mejor protegidos."
plan: 2026-12-07-security-hardening
manual: security-hardening-2.pdf
techManual: security-hardening-2.tech.md
published: true
---

## Qué cambia

No hay pantallas nuevas ni nada que activar, pero algunas acciones que antes estaban permitidas ahora no lo están.

- **Gestión de usuarios.** Un Administrador ya no puede gestionar a los super administradores. Un Propietario ya no puede gestionar a los administradores de su cuenta. Los super administradores siguen gestionando a todos.
- **Verificación en dos pasos.** Hasta que no introduzcas el código no puedes hacer nada más.
- **Notificaciones.** Al enviarlas desde **Notificaciones → Enviar notificación**, el mensaje admite un formato sencillo: negrita, cursiva, listas y enlaces.
- **Imagen de perfil y campos de archivo.** Cada campo solo admite su tipo de archivo. Un Usuario no puede usar como imagen de perfil un archivo de un compañero que solo sea visible dentro de la cuenta.
- **Empleados y empresas.** El Propietario los gestiona desde **Administración → Empleados** y **Propiedades → Empresas**. Las pantallas de administración, y mover un empleado a otra cuenta, son solo de administradores.
- **Textos y avisos de error.** Lo que escriben las personas se muestra de forma segura, y los fallos en acciones masivas ya no enseñan detalles internos.

## A quién afecta

A administradores, propietarios y usuarios, y a quienes conecten aplicaciones externas.

## Qué conviene saber

- **Aplicaciones externas.** Un usuario con verificación en dos pasos ya no puede conectarlas con su contraseña: la conexión se rechaza. Hay que crear un token en **Perfil → Tokens de API** y ponerlo en la aplicación en lugar de la contraseña.
- Si no ves **Tokens de API**, pide a un administrador que active **Permitir tokens de API** en la cuenta. Sin esa opción, ese usuario no podrá conectar la aplicación.
- Si la plataforma exige la verificación en dos pasos a todos, todas las aplicaciones necesitan un token.
- La campana y el listado de notificaciones muestran el texto sin formato; se ve al abrir la notificación y en el correo.
