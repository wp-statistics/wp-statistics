<?php

namespace WP_Statistics\Exception;

use Exception;

class LicenseException extends Exception
{
    private $status;
    private $refusal = [];

    public function __construct($message, $status = '', $code = 0, $previous = null) {
        parent::__construct($message, $code, $previous);

        $this->status = $status;
    }

    public function getStatus()
    {
        return $this->status;
    }

    /**
     * What the license server said when it refused the key. Empty when it did not answer.
     *
     * @param array $refusal See LicenseHelper::parseRefusal().
     *
     * @return self
     */
    public function setRefusal(array $refusal)
    {
        $this->refusal = $refusal;

        return $this;
    }

    public function getRefusal()
    {
        return $this->refusal;
    }
}