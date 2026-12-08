<?php

/**
 * @package     FastComments\Library
 * @copyright   (C) 2026 FastComments. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

namespace FastComments\Library\Api;

\defined('_JEXEC') or die;

final class PagesApiException extends \RuntimeException
{
    public static function fromStatus(string $method, string $path, int $status): self
    {
        return new self(\sprintf('FastComments API %s %s answered with status %d.', $method, $path, $status));
    }
}
