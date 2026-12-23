<?php

namespace App\Libraries;

use CodeIgniter\HTTP\Files\UploadedFile;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Guarda y sirve los adjuntos de los tickets.
 *
 * Los ficheros están en public/upload/tickets, pero nginx no los entrega
 * directamente: pasa la petición por la aplicación, que comprueba la sesión o
 * la clave de la API. Ver nginx/conf.d/adjuntos.inc en el servidor.
 */
class Adjuntos
{
    /** Tipos que el navegador puede abrir; el resto se descarga. */
    private const VISIBLES = [
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'webp' => 'image/webp',
        'gif'  => 'image/gif',
        'bmp'  => 'image/bmp',
        'mp4'  => 'video/mp4',
        'webm' => 'video/webm',
        'mov'  => 'video/quicktime',
        'mp3'  => 'audio/mpeg',
        'm4a'  => 'audio/mp4',
        'ogg'  => 'audio/ogg',
        'wav'  => 'audio/wav',
        'aac'  => 'audio/aac',
        'flac' => 'audio/flac',
        'pdf'  => 'application/pdf',
    ];

    /**
     * Lo único que se puede subir: tipo real del fichero, leído de su
     * contenido, y la extensión con la que se guarda. SVG queda fuera a
     * propósito porque puede llevar código.
     */
    private const PERMITIDOS = [
        'image/jpeg'        => 'jpg',
        'image/png'         => 'png',
        'image/webp'        => 'webp',
        'image/gif'         => 'gif',
        'image/bmp'         => 'bmp',
        'image/x-ms-bmp'    => 'bmp',
        'image/heic'        => 'heic',
        'image/heif'        => 'heif',
        'video/mp4'         => 'mp4',
        'video/x-m4v'       => 'mp4',
        'video/quicktime'   => 'mov',
        'video/webm'        => 'webm',
        'video/3gpp'        => '3gp',
        'video/x-msvideo'   => 'avi',
        'video/x-matroska'  => 'mkv',
        'audio/mpeg'        => 'mp3',
        'audio/mp4'         => 'm4a',
        'audio/x-m4a'       => 'm4a',
        'audio/ogg'         => 'ogg',
        'application/ogg'   => 'ogg',
        'audio/wav'         => 'wav',
        'audio/x-wav'       => 'wav',
        'audio/aac'         => 'aac',
        'audio/x-hx-aac-adts' => 'aac',
        'audio/flac'        => 'flac',
        'audio/x-flac'      => 'flac',
        'audio/amr'         => 'amr',
    ];

    /** Por encima de esto, abrir la imagen con GD agotaría la memoria. */
    public const MAX_PIXELES = 40_000_000;

    public static function carpeta(): string
    {
        return FCPATH . 'upload/tickets/';
    }

    /**
     * Comprueba los ficheros antes de guardar nada. Devuelve el mensaje de
     * error, o null si se pueden guardar todos.
     *
     * @param UploadedFile[]|UploadedFile|null $ficheros
     */
    public static function error($ficheros): ?string
    {
        foreach (self::lista($ficheros) as $fichero) {
            // El navegador envía un hueco vacío cuando no se adjunta nada.
            if ($fichero->getError() === UPLOAD_ERR_NO_FILE) {
                continue;
            }

            $nombre = $fichero->getClientName();

            if (in_array($fichero->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
                return "«{$nombre}» es demasiado grande: el máximo son 64 MB.";
            }

            if (! $fichero->isValid()) {
                return "«{$nombre}» no se ha podido subir. Inténtalo de nuevo.";
            }

            if (! isset(self::PERMITIDOS[self::tipoReal($fichero)])) {
                return "«{$nombre}» no se puede adjuntar: solo se admiten imágenes, vídeos y audios.";
            }
        }

        return null;
    }

    private static function tipoReal(UploadedFile $fichero): string
    {
        $tipo = $fichero->getMimeType();

        // Un MP3 sin etiquetas ID3 no siempre se reconoce: se mira si empieza
        // por la marca de una trama MPEG de audio, capa III.
        if ($tipo === 'application/octet-stream' && strtolower($fichero->getClientExtension()) === 'mp3') {
            $inicio = (string) file_get_contents($fichero->getTempName(), false, null, 0, 2);

            if (strlen($inicio) === 2 && $inicio[0] === "\xFF" && (ord($inicio[1]) & 0xE6) === 0xE2) {
                return 'audio/mpeg';
            }
        }

        return $tipo;
    }

    /**
     * Mueve los ficheros subidos a la carpeta del ticket y crea la miniatura
     * de las imágenes. Los BMP se convierten a PNG: ocupan mucho menos y GD,
     * tal como lo usa CodeIgniter, no sabe hacerles la miniatura.
     *
     * @param UploadedFile[]|UploadedFile|null $ficheros
     *
     * @return list<array{filename: string, type: string}> Lo que se guarda en `media`.
     */
    public static function guardar($ficheros, int $ticketId): array
    {
        $guardados = [];
        $carpeta   = self::carpeta() . $ticketId;

        foreach (self::lista($ficheros) as $fichero) {
            if (! $fichero->isValid() || $fichero->hasMoved()) {
                continue;
            }

            // Segunda barrera, por si alguien llama sin pasar por error().
            $tipo = self::tipoReal($fichero);
            if (! isset(self::PERMITIDOS[$tipo])) {
                continue;
            }

            if (! is_dir($carpeta . '/thumbnails')) {
                mkdir($carpeta . '/thumbnails', 0775, true);
            }

            $clase    = $tipo === 'application/ogg' ? 'audio' : strstr($tipo, '/', true);
            $esImagen = $clase === 'image';
            $nombre   = time() . '_' . bin2hex(random_bytes(10)) . '.' . self::PERMITIDOS[$tipo];
            $fichero->move($carpeta, $nombre);

            if ($esImagen) {
                $nombre = self::convertirBmp($carpeta, $nombre);
                self::crearMiniatura($carpeta, $nombre);
            }

            $guardados[] = [
                'filename' => $ticketId . '/' . $nombre,
                'type'     => $clase,
            ];
        }

        return $guardados;
    }

    /** Borra ficheros recién guardados, si después falla el registro. */
    public static function borrar(array $guardados): void
    {
        foreach ($guardados as $item) {
            $ruta = self::carpeta() . $item['filename'];
            @unlink($ruta);
            @unlink(dirname($ruta) . '/thumbnails/' . basename($ruta));
        }
    }

    /** @return UploadedFile[] */
    public static function lista($ficheros): array
    {
        if ($ficheros instanceof UploadedFile) {
            return [$ficheros];
        }

        return array_values(array_filter((array) $ficheros, static fn ($f) => $f instanceof UploadedFile));
    }

    /**
     * Responde con un adjunto. Quien llama ya ha comprobado los permisos.
     *
     * Detrás de nginx se devuelve X-Accel-Redirect y es él quien envía el
     * fichero, con lo que los vídeos se pueden adelantar y PHP queda libre.
     */
    public static function servir(ResponseInterface $respuesta, string $relativa): ResponseInterface
    {
        // [ticket/][thumbnails/]fichero, sin nada que permita salir de la carpeta.
        if (! preg_match('#^(\d+/)?(thumbnails/)?[A-Za-z0-9_-][A-Za-z0-9_.-]*$#D', $relativa)
            || ! is_file(self::carpeta() . $relativa)) {
            return $respuesta->setStatusCode(404)->setContentType('text/plain')->setBody('Adjunto no encontrado');
        }

        $tipo = self::VISIBLES[strtolower(pathinfo($relativa, PATHINFO_EXTENSION))] ?? null;

        $respuesta->setHeader('Content-Type', $tipo ?? 'application/octet-stream')
                  ->setHeader('Content-Disposition', ($tipo ? 'inline' : 'attachment') . '; filename="' . basename($relativa) . '"')
                  ->setHeader('X-Content-Type-Options', 'nosniff')
                  ->setHeader('Cache-Control', 'private, max-age=3600');

        if (str_starts_with($_SERVER['SERVER_SOFTWARE'] ?? '', 'nginx')) {
            return $respuesta->setHeader('X-Accel-Redirect', '/_adjuntos/' . $relativa)->setBody('');
        }

        return $respuesta->setBody(file_get_contents(self::carpeta() . $relativa));
    }

    private static function convertirBmp(string $carpeta, string $nombre): string
    {
        $ruta = $carpeta . '/' . $nombre;
        $info = @getimagesize($ruta);

        if (! $info || $info[2] !== IMAGETYPE_BMP || $info[0] * $info[1] > self::MAX_PIXELES) {
            return $nombre;
        }

        $imagen = @imagecreatefrombmp($ruta);
        $nuevo  = pathinfo($nombre, PATHINFO_FILENAME) . '.png';

        if (! $imagen || ! imagepng($imagen, $carpeta . '/' . $nuevo)) {
            log_message('error', 'No se pudo convertir el BMP ' . $nombre);

            return $nombre;
        }

        unlink($ruta);

        return $nuevo;
    }

    private static function crearMiniatura(string $carpeta, string $nombre): void
    {
        try {
            \Config\Services::image()
                ->withFile($carpeta . '/' . $nombre)
                ->fit(100, 100, 'center')
                ->save($carpeta . '/thumbnails/' . $nombre);
        } catch (\Throwable $e) {
            log_message('error', 'Fallo al generar thumbnail: ' . $e->getMessage());
        }
    }
}
