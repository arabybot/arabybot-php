<?php

namespace WHMCS\Module\Addon\Arabybot;

class ApiException extends \Exception
{
    /** No answer, a busy service or too many requests: the same message can be sent again later. */
    const LATER = 'later';

    /** The key, the plan or the number: nothing will go until somebody fixes it. */
    const ACCOUNT = 'account';

    /** WhatsApp stopped answering after it had the message: it may have arrived, so it is not sent again. */
    const UNCERTAIN = 'uncertain';

    /** This message will never go: a wrong number, a template with other values, a client who opted out. */
    const REFUSED = 'refused';

    /** @var string */
    public $kind;

    /** @var string ArabyBot's error code */
    public $reason;

    public function __construct($kind, $reason, $message)
    {
        parent::__construct($message);
        $this->kind   = $kind;
        $this->reason = $reason;
    }
}
