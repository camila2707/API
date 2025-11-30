<?php

/**
 * Helper para devolver respuestas JSON
 */
class Response
{
    public static function json($data, int $status = 200)
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        if (json_last_error() !== JSON_ERROR_NONE) {
            error_log("JSON ERROR: " . json_last_error_msg());
        }

        echo json_encode($data, JSON_UNESCAPED_UNICODE);
    }
}
