<?php

declare(strict_types=1);

namespace App\Core;

final class Session
{
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $savePath = session_save_path();

        if ($savePath === '' || !is_writable($savePath)) {
            session_save_path(sys_get_temp_dir());
        }

        session_start();
    }
}
