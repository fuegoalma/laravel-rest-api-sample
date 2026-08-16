<?php

namespace App\Contracts\Service;

use App\Exceptions\ImageProcessingException;

/**
 * Turns an image file into the bytes that get stored.
 *
 * Deliberately capability-level: the output format, the bounding box and the
 * compression quality are the implementation's business, configured once when
 * it is built. Nothing here names an imaging library, so which extension the
 * stored file carries is a DI decision rather than something callers must know.
 */
interface ImageEncoderInterface
{
    /**
     * @param string $sourcePath absolute path of the file to encode
     *
     * @return string the encoded image bytes
     *
     * @throws ImageProcessingException when the file holds no decodable image.
     *         Implementations MUST translate their library's native failure
     *         into this exception: PhotoService keys its 422 response off that
     *         type, so anything else surfaces to the client as a 500. The
     *         message reaches the client, so keep paths and internals out of it.
     */
    public function encode(string $sourcePath): string;

    /** File extension the encoded bytes are stored under, without a leading dot. */
    public function extension(): string;
}
