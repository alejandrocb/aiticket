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
        'pdf'  => 'application/pdf',
    ];

    /** Por encima de esto, abrir la imagen con GD agotaría la memoria. */
    public const MAX_PIXELES = 40_000_000;

    public static function carpeta(): string
    {
        return FCPATH . 'upload/tickets/';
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

            if (! is_dir($carpeta . '/thumbnails')) {
                mkdir($carpeta . '/thumbnails', 0775, true);
            }

            $esImagen = str_starts_with($fichero->getMimeType(), 'image/');
            $nombre   = $fichero->getRandomName();
            $fichero->move($carpeta, $nombre);

            if ($esImagen) {
                $nombre = self::convertirBmp($carpeta, $nombre);
                self::crearMiniatura($carpeta, $nombre);
            }

            $guardados[] = [
                'filename' => $ticketId . '/' . $nombre,
                'type'     => $esImagen ? 'image' : 'video',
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
