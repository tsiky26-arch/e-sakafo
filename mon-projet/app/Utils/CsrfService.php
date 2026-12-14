<?php

declare(strict_types=1);

namespace App\Utils;

use flight\Session;

final class CsrfService
{
    private const SESSION_KEY = 'csrf_token';

    /** @var Session */
    private $session;

    public function __construct(Session $session)
    {
        $this->session = $session;
    }

    public function token(): string
    {
        $token = $this->session->get(self::SESSION_KEY);
        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            $this->session->set(self::SESSION_KEY, $token);
        }

        return $token;
    }

    public function rotate(): string
    {
        $token = bin2hex(random_bytes(32));
        $this->session->set(self::SESSION_KEY, $token);
        return $token;
    }

    /**
     * @param mixed $submittedToken
     */
    public function isValid($submittedToken): bool
    {
        return is_string($submittedToken)
            && $submittedToken !== ''
            && hash_equals($this->token(), $submittedToken);
    }
}
