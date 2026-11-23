<?php

namespace App\Support;

class BackgroundCommand
{
    /**
     * Lance une commande Artisan sans bloquer la requête HTTP.
     *
     * Compatible Windows et Linux.
     *
     * @param array<int, string> $arguments
     */
    public static function artisan(array $arguments): void
    {
        $logDirectory = storage_path('logs');

        if (!is_dir($logDirectory)) {
            mkdir($logDirectory, 0775, true);
        }

        $logFile = $logDirectory . DIRECTORY_SEPARATOR . 'crawler-process.log';

        $parts = array_merge(
            [PHP_BINARY, base_path('artisan')],
            array_map('strval', $arguments)
        );

        $commandLine = implode(' ', array_map('escapeshellarg', $parts));

        if (PHP_OS_FAMILY === 'Windows') {
            $command = 'start "" /B '
                . $commandLine
                . ' >> '
                . escapeshellarg($logFile)
                . ' 2>&1';

            $process = popen($command, 'r');

            if (!is_resource($process)) {
                throw new \RuntimeException(
                    'Unable to start background Artisan process.'
                );
            }

            pclose($process);

            return;
        }

        $command = 'nohup '
            . $commandLine
            . ' >> '
            . escapeshellarg($logFile)
            . ' 2>&1 < /dev/null &';

        exec($command, $output, $exitCode);

        if ($exitCode !== 0) {
            throw new \RuntimeException(
                'Unable to start background Artisan process.'
            );
        }
    }
}