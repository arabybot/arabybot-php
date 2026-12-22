<?php

declare(strict_types=1);

namespace Box\Mod\Arabybot\Lib;

/** Why ArabyBot did not take a request, and so what to do with the message. */
class ApiException extends \Exception
{
    /** No answer or too many requests: try again later. */
    public const string LATER = 'later';

    /** The key, the plan or the number: every message would be refused the same way until it is put right. */
    public const string ACCOUNT = 'account';

    /** The message may have arrived: sending it again could deliver it twice. */
    public const string UNCERTAIN = 'uncertain';

    /** This message is refused for good. */
    public const string REFUSED = 'refused';

    public function __construct(public readonly string $kind, public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }
}
