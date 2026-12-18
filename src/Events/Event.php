<?php

declare(strict_types=1);

namespace Juksgraphic\ChatBot\Events;

/**
 * Moments of ask() you can listen to.
 */
enum Event: string
{
    /** Question received, before any search. */
    case Asking = 'asking';

    /** Documents searched; has sources. */
    case Searched = 'searched';

    /** Bot refused; has answer and maybe guard. */
    case Refused = 'refused';

    /** Answer ready and saved; refused ones too. */
    case Answered = 'answered';

    /** An error stopped the question; has error. */
    case Failed = 'failed';
}
