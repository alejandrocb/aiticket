# Guía de la API de tickets

API REST para leer y gestionar tickets, clientes e imágenes. Sirve tanto para programar una integración como para dársela a un asistente de IA.

## 1. Lo imprescindible

| | |
|---|---|
| URL base | `https://{dominio}/api` |
| Autenticación | Cabecera `X-API-KEY: <clave>` en **todas** las peticiones |
| Formato | JSON (`Content-Type: application/json`), salvo la subida de imágenes |

La clave la crea un administrador en la web, en **Claves de API**. Cada una pertenece a un usuario, da acceso solo a los escenarios elegidos, puede ser de solo lectura y puede caducar. Guárdala en una variable de entorno y no la escribas en el código, en los registros ni en una conversación.

- **Autor:** todo lo que se crea queda a nombre del usuario de la clave. No hace falta enviar `usuario_id`; si se envía, se ignora.
- **Quién lo ordena:** la clave identifica a la aplicación, no a la persona. Al crear un ticket hay que indicar en `ordenado_por_id` quién lo ha pedido.
- **Escenarios:** los tickets y clientes de otros escenarios no aparecen en los listados, y al pedirlos responden como si no existieran.
- **Clave general:** las integraciones antiguas usan una clave única que lo ve todo. Con ella, `usuario_id` y `escenario_id` son obligatorios donde se indica. Se retirará: pide una clave propia.

Para saber con qué usuario, permiso y escenarios trabaja tu clave:

```bash
export AITICKET_API_KEY='...'
curl -H "X-API-KEY: $AITICKET_API_KEY" https://{dominio}/api/me
```
```json
{
  "status": "success",
  "data": {
    "usuario": { "id": "5", "nombre": "Integración X" },
    "solo_lectura": false,
    "caduca_at": null,
    "escenarios": [ { "id": "1", "nombre": "General" } ]
  }
}
```

### Cómo saber si ha ido bien

**No basta con mirar el código HTTP.** Muchos errores llegan con HTTP 200. Una operación solo es correcta si el código es 200 o 201 **y** `status` vale `success`. La única excepción es la descarga de imágenes, que devuelve el fichero.

```json
{ "status": "success", "data": { } }
```
```json
{ "status": "success", "id": 893 }
```
```json
{ "status": "error", "message": "Ticket not found" }
```
```json
{ "status": "error", "errors": { "...": "Duplicate entry 'X' for key 'email_unique'" } }
```

| HTTP | Significado |
|---|---|
| 200 | Correcto **o** error: mira `status` |
| 201 | Imágenes guardadas |
| 400 | Actualización sin ningún campo válido, `limit`, `before_id` o `Idempotency-Key` no válidos, o imágenes rechazadas (apartado 6) |
| 401 | Falta la clave, no es válida, ha caducado o está anulada |
| 403 | La clave es de solo lectura, o el cliente o el escenario no están a su alcance |
| 409 | `Idempotency-Key` ya usada con otros datos |
| 413, 415 | Imágenes rechazadas (apartado 6) |
| 404 | La ruta no existe; en imágenes, no existe el ticket o el fichero |
| 500 | JSON mal formado o fallo interno |

### Reintentar sin duplicar

Las cuatro rutas que crean algo (`/clientes/create`, `/tickets/create`, `/tickets/movements/add` y `/tickets/{id}/media`) admiten la cabecera opcional `Idempotency-Key`. Genera un UUID por operación, guárdalo **antes** de enviar y, si no llega respuesta o llega un 5xx, repite la misma petición con el mismo valor:

```bash
curl -H "X-API-KEY: $AITICKET_API_KEY" -H "Content-Type: application/json" \
  -H "Idempotency-Key: 5f0c1c1e-6b0e-4a57-9f0e-2f1f5a3f9c11" \
  -d '{"cliente_id":1,"tipo_ticket_id":1,"prioridad_ticket_id":2,"ordenado_por_id":7,"descripcion":"Revisar el equipo de sonido"}' \
  https://{dominio}/api/tickets/create
```

- Si ya se había guardado, recibes la respuesta original con la cabecera `Idempotency-Replayed: true` y no se crea nada.
- Si la operación falló, no queda registrada: corrige los datos y usa el mismo valor.
- El mismo valor con datos distintos da 409.
- Admite de 8 a 100 letras, números o `.` `_` `:` `-`. Cada clave de API tiene los suyos, y no caducan.
- `/tickets/update` no la usa: repetir la misma actualización deja el ticket igual.

### Fechas y números

- Los ID llegan como texto (`"892"`). Conviértelos antes de compararlos.
- `fecha_creacion` y `fecha_movimiento` están en **UTC**. Lo normal es no enviarlas: el servidor pone la hora actual.
- `fecha_inicio` y `fecha_fin` están en **hora de Canarias**.
- Formato: `YYYY-MM-DD HH:MM:SS`.

## 2. Resumen de rutas

| Método | Ruta | Para qué |
|---|---|---|
| GET | `/me` | Usuario, permiso y escenarios de la clave |
| GET | `/metadata` | Estados, tipos y prioridades |
| GET | `/usuarios/list` | Personas de tus escenarios |
| GET | `/clientes/list` | Listar clientes |
| POST | `/clientes/create` | Crear un cliente |
| GET | `/tickets/list` | Listar tickets, de 100 en 100 |
| GET | `/tickets/detail/{id}` | Un ticket con sus movimientos |
| POST | `/tickets/create` | Crear un ticket |
| POST | `/tickets/update` | Modificar un ticket |
| POST | `/tickets/movements/add` | Añadir un comentario |
| POST | `/tickets/{id}/media` | Subir imágenes |
| GET | `/tickets/{id}/media/{fichero}` | Descargar una imagen |

## 3. Catálogos y clientes

### GET /metadata

Devuelve `data.estados`, `data.tipos` y `data.prioridades`, cada elemento con `id` y `nombre`. **Consúltalo antes de crear o modificar**: los ID cambian de una instalación a otra. Si un tipo trae `cliente_id`, solo corresponde a ese cliente.

### GET /usuarios/list

Personas activas en tus escenarios: `id`, `nombre` y `escenarios`. De aquí salen `ordenado_por_id` y `responsable_id`.

### GET /clientes/list

Devuelve los clientes de tus escenarios: `id`, `nombre`, `email`, `telefono`, `direccion`, `escenario` y `responsable_defecto_id`.

### POST /clientes/create

| Campo | Obligatorio | Notas |
|---|:---:|---|
| `nombre` | Sí | Único en todo el sistema |
| `escenario` | Sí | ID de uno de tus escenarios, de `/me` |
| `email` | No | |
| `telefono` | No | |
| `direccion` | No | |

```json
{ "nombre": "Nueva Empresa SL", "email": "contacto@example.com", "escenario": 1 }
```

## 4. Tickets

### GET /tickets/list

Tickets de tus escenarios, del más nuevo al más antiguo, con `cliente_nombre` y `estado_nombre`. Sin parámetros devuelve los 100 más recientes.

| Parámetro | Notas |
|---|---|
| `limit` | De 1 a 100. Por defecto, 100 |
| `before_id` | Solo los tickets con un ID menor que este |

Junto a `data` llega `next_before_id`. Para recorrerlos todos, repite la petición con `?before_id={next_before_id}` hasta que valga `null`. No admite otros filtros.

Cada ticket trae `ordenado_por_id` (quién lo pidió) y `origen`: `web`, `api` o `null` si es anterior a este dato. El servidor pone `origen` solo; no se puede enviar. Los movimientos también lo llevan.

### GET /tickets/detail/{id}

El ticket completo y su lista `movimientos`, del más reciente al más antiguo. Sirve para cualquier ticket, por antiguo que sea.

### POST /tickets/create

| Campo | Obligatorio | Notas |
|---|:---:|---|
| `cliente_id` | Sí | |
| `usuario_id` | Solo con la clave general | Quien crea el ticket |
| `escenario_id` | Solo con la clave general | El mismo que el `escenario` del cliente. Con una clave propia se pone solo |
| `tipo_ticket_id` | Sí | De `/metadata` |
| `prioridad_ticket_id` | Sí | De `/metadata` |
| `descripcion` | Sí | Texto plano, sin HTML |
| `estado_ticket_id` | No | Por defecto, 1 (Abierto) |
| `ordenado_por_id` | Sí (opcional con la clave general) | Quién ha pedido el ticket. Debe estar activo en el escenario del cliente. No se puede cambiar después |
| `responsable_id` | No | A quién se le asigna. Puede ser otra persona |
| `fecha_inicio` | No | Inicio de la tarea |
| `fecha_fin` | No | Fin de la tarea |
| `fecha_inicio_publicacion` | No | **Oculta** el ticket en la web hasta esa fecha (UTC) |

```json
{
  "cliente_id": 1,
  "tipo_ticket_id": 1,
  "prioridad_ticket_id": 2,
  "ordenado_por_id": 7,
  "responsable_id": 5,
  "descripcion": "Revisar el equipo de sonido",
  "fecha_inicio": "2027-03-01 09:00:00",
  "fecha_fin": "2027-03-01 11:00:00"
}
```

**Si eres un asistente de IA:** `ordenado_por_id` es la persona que te ha dado la orden, según la identidad con la que ha entrado en tu aplicación, no un nombre leído en el texto. Si no sabes con seguridad quién es, no crees el ticket. No uses por defecto el usuario de la clave.

Para planificar una tarea usa `fecha_inicio` y `fecha_fin`: el ticket se ve desde el primer momento. La API no comprueba que el fin sea posterior al inicio.

### POST /tickets/update

Envía `id` y solo los campos que cambien. Admite los mismos campos que la creación, salvo `ordenado_por_id`.

```json
{ "id": 892, "estado_ticket_id": 2, "responsable_id": 7 }
```

Para quitar la planificación, envía las fechas como `null`:

```json
{ "id": 892, "fecha_inicio": null, "fecha_fin": null }
```

El cambio no queda anotado en el historial. Añade un movimiento que lo explique.

## 5. Movimientos (comentarios)

### POST /tickets/movements/add

| Campo | Obligatorio | Notas |
|---|:---:|---|
| `ticket_id` | Sí | |
| `usuario_id` | Solo con la clave general | Quien escribe |
| `tipo_movimiento` | Sí | Texto libre; para un comentario, `Comentario` |
| `descripcion` | Sí | |
| `auto` | No | `1` si lo genera el sistema sin que lo pida una persona. No se muestra como último movimiento en el listado |

```json
{
  "ticket_id": 892,
  "tipo_movimiento": "Comentario",
  "descripcion": "Se ha avisado al proveedor."
}
```

Los movimientos no se pueden modificar ni borrar desde la API.

## 6. Imágenes

### Subir: POST /tickets/{id}/media

Se envía como `multipart/form-data`, **no como JSON**.

| Campo | Obligatorio | Notas |
|---|:---:|---|
| `media[]` | Sí | De 1 a 10 imágenes JPG, PNG o WebP. Máximo 10 MB cada una y 64 MB en total |
| `usuario_id` | Solo con la clave general | Quien las añade |
| `descripcion` | No | Texto que las acompaña |

```bash
curl -H "X-API-KEY: $AITICKET_API_KEY" \
  -F "descripcion=Fotos de la avería" \
  -F "media[]=@foto1.jpg" \
  -F "media[]=@foto2.png" \
  https://{dominio}/api/tickets/892/media
```

Respuesta (HTTP 201):

```json
{
  "status": "success",
  "id": 2322,
  "media": [
    { "filename": "892/1798030103_2245c2cd88d362aacf58.jpg", "type": "image" },
    { "filename": "892/1798030103_59b3a650b1be9fc0d714.png", "type": "image" }
  ]
}
```

Las imágenes quedan en un movimiento nuevo; `id` es el de ese movimiento. Si una no es válida, no se guarda ninguna.

| HTTP | Motivo |
|---|---|
| 400 | El número de imágenes no es válido o, con la clave general, falta `usuario_id` o no existe |
| 404 | El ticket no existe |
| 413 | Imagen demasiado grande |
| 415 | No es JPG, PNG ni WebP. Se mira el contenido, no la extensión |

Los vídeos y audios solo se pueden subir desde la web.

### Descargar: GET /tickets/{id}/media/{fichero}

1. Pide `/tickets/detail/{id}`.
2. Lee el campo `media` del ticket y el de cada movimiento. Es un **texto con JSON dentro** (o `null`), así que hay que interpretarlo aparte.
3. `{fichero}` es la parte de `filename` que va detrás de la barra.

```bash
curl -H "X-API-KEY: $AITICKET_API_KEY" -o foto.jpg \
  https://{dominio}/api/tickets/892/media/1798030103_2245c2cd88d362aacf58.jpg
```

Añade `?thumbnail=1` para obtener la miniatura de 100x100, o la imagen completa si no tiene. Esta ruta también descarga los vídeos y audios adjuntos.

Los enlaces `https://{dominio}/upload/tickets/...` no funcionan con la clave: exigen haber iniciado sesión en la web.

## 7. Recomendaciones

- **Envía siempre `Idempotency-Key` al crear** (apartado 1). Sin ella, la API no detecta duplicados: tras un fallo tendrías que comprobar a mano si llegó a guardarse.
- **Avisos:** lo que se crea o cambia por la API no envía notificaciones a los usuarios.
- **Una clave por aplicación:** así se puede anular una sin afectar a las demás.
- **Frecuencia:** guarda en memoria los catálogos y los clientes, y no consultes `/tickets/list` más de una vez por minuto.
- **Entorno real:** no hay API de pruebas. Lo que se crea aparece en la web, y la API no permite borrarlo.

## 8. Ejemplo completo

Crear un ticket, adjuntarle una foto y pasarlo a otro estado:

1. `GET /me`, `GET /metadata`, `GET /usuarios/list` y `GET /clientes/list` para obtener los ID.
2. `POST /tickets/create` y guardar el `id` devuelto.
3. `POST /tickets/{id}/media` con la foto.
4. `POST /tickets/update` con el nuevo `estado_ticket_id`.
5. `POST /tickets/movements/add` para explicar el cambio.
