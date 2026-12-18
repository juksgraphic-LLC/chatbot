<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Exceptions;

/**
 * Thrown when the API key is refused (401, 403).
 */
final class AuthenticationException extends ApiException {}
