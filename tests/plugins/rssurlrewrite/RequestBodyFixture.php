<?php

/**
 * ActionModeTest's child requires this file to post a request body without
 * a web server: it stands in for the php:// wrapper, so that
 * file_get_contents('php://input') reads the body named in
 * RUTORRENT_REQUEST_BODY. It answers only php://input.
 */
class RequestBodyFixture
{
    public $context;
    private $body = '';
    private $position = 0;

    public static function install()
    {
        stream_wrapper_unregister('php');
        stream_wrapper_register('php', __CLASS__);
    }

    public function stream_open($path, $mode, $options, &$openedPath)
    {
        if ($path !== 'php://input') {
            return false;
        }
        $this->body = (string) getenv('RUTORRENT_REQUEST_BODY');
        return true;
    }

    public function stream_read($count)
    {
        $chunk = (string) substr($this->body, $this->position, $count);
        $this->position += strlen($chunk);
        return $chunk;
    }

    public function stream_eof()
    {
        return $this->position >= strlen($this->body);
    }

    public function stream_stat()
    {
        return ['size' => strlen($this->body)];
    }
}
