<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Conversation;

/**
 * Who wrote a message.
 */
enum Role: string
{
    /** Instructions for the model. */
    case System = 'system';

    /** The person asking questions. */
    case User = 'user';

    /** The model. */
    case Assistant = 'assistant';
}
