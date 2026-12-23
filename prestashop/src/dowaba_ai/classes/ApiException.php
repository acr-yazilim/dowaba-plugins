<?php
/**
 * DoWaba AI for PrestaShop - API error
 *
 * Thrown by the reader and order classes when a request cannot be answered.
 * The API controller turns it into a JSON response: HTTP status + short error code + note.
 * Keep the payload small: DoWaba shows only the first 500 characters of an error to the assistant.
 *
 * @author    Aydın Acar <support@dowaba.com>
 * @copyright 2024-2026 Aydın Acar (DoWaba)
 * @license   https://opensource.org/licenses/MIT  MIT License
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class DowabaApiException extends Exception
{
    /** @var array Extra fields of the JSON response */
    private $extra;

    /**
     * @param int $status HTTP status code
     * @param string $error Short machine readable code, e.g. "variant_required"
     * @param string $note What the assistant should do next (English)
     * @param array $extra More fields for the JSON response
     */
    public function __construct(int $status, string $error, string $note = '', array $extra = [])
    {
        parent::__construct($error, $status);
        if ('' !== $note) {
            // DoWaba shows the assistant only the first 500 characters, so the note comes first.
            $extra = array_merge(['note' => $note], $extra);
        }
        $this->extra = $extra;
    }

    public function getPayload(): array
    {
        return array_merge(['error' => $this->getMessage()], $this->extra);
    }
}
