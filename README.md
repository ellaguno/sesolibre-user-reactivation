# SesoLibre User Reactivation

Plugin de WordPress que invita a volver a escribir a los autores inactivos con un correo personalizado: tu mensaje, sus últimas entradas y lo más reciente del blog.

![SesoLibre User Reactivation](.wordpress-org/banner-772x250.png)

## Características

- Periodo de inactividad, roles incluidos y opción de considerar solo a usuarios con entradas publicadas.
- Envío automático semanal o manual desde la página de ajustes, más un correo de prueba.
- Envío en segundo plano por lotes (WP-Cron), sin cortes por tiempo en sitios grandes.
- **Respeta a tus usuarios:** enlace de baja en cada correo (también como cabecera `List-Unsubscribe`), opción de baja en el perfil y días mínimos entre correos.
- Mensaje con editor visual (`{display_name}` inserta el nombre), remitente configurable y diseño responsivo.
- Interfaz en inglés con traducción al español (es_ES y es_MX).

No se conecta a servicios externos: los correos salen con la configuración de correo del sitio (`wp_mail`).

## Instalación

1. Sube la carpeta `sesolibre-user-reactivation` a `/wp-content/plugins/` o instala el ZIP desde Plugins → Añadir nuevo.
2. Actívalo y configúralo en **Ajustes → User Reactivation**. Envíate un correo de prueba.

Si usabas la versión anterior ("User Reactivation Email", carpeta `recover-users`/`user-reactivation`), desactívala y bórrala antes: los ajustes se conservan.

## Desarrollo

```bash
bin/build-zip.sh   # genera dist/sesolibre-user-reactivation-<versión>.zip
```

El script comprueba que la versión de la cabecera, la constante y el `Stable tag` del readme coincidan. Los recursos para WordPress.org están en `.wordpress-org/`.

Requisitos: WordPress 5.3+ y PHP 7.0+.

## Licencia

GPL v2 o posterior. Autor: Eduardo Llaguno — [sesolibre.com](https://sesolibre.com)
