<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Sert le site de démonstration local (dossier demo-site/)
 * sur http://127.0.0.1:8077/ pour tester le crawler de bout en bout
 * sans dépendre d'un site réel.
 */
class ServeDemoSiteCommand extends Command
{
    protected $signature = 'crawler:serve-demo {--port=8077 : Port HTTP du serveur de démonstration}';

    protected $description = 'Démarre le site de démonstration local utilisé par la source de test';

    public function handle(): int
    {
        $port = (int) $this->option('port');
        $documentRoot = base_path('demo-site');

        if (! is_dir($documentRoot)) {
            $this->error('Dossier demo-site/ introuvable.');

            return self::FAILURE;
        }

        if ($port < 1 || $port > 65535) {
            $this->error('Port invalide : '.$port);

            return self::INVALID;
        }

        // Le serveur doit survivre à la commande. `nohup … &` est POSIX :
        // sous Windows il faut `start /B`, sinon la commande ne démarre
        // rien et annonce pourtant un succès.
        $logFile = storage_path('logs/demo-site.log');
        $php = escapeshellarg(PHP_BINARY);
        $root = escapeshellarg($documentRoot);
        $log = escapeshellarg($logFile);

        if (PHP_OS_FAMILY === 'Windows') {
            $command = sprintf('start "" /B %s -S 127.0.0.1:%d -t %s >> %s 2>&1', $php, $port, $root, $log);
            pclose(popen($command, 'r'));
            $pid = '';
        } else {
            $command = sprintf('nohup %s -S 127.0.0.1:%d -t %s >> %s 2>&1 & echo $!', $php, $port, $root, $log);
            $pid = trim((string) shell_exec($command));
        }

        // Vérification réelle plutôt qu'un simple usleep : un port déjà
        // occupé ou un serveur qui n'a pas démarré doit être signalé.
        $socket = @fsockopen('127.0.0.1', $port, $errno, $errstr, 2.0);

        if ($socket === false) {
            $this->error(sprintf(
                'Le serveur de démonstration n\'a pas démarré sur le port %d (%s). Consultez %s.',
                $port,
                $errstr !== '' ? $errstr : 'port occupé',
                $logFile
            ));

            return self::FAILURE;
        }

        fclose($socket);

        $this->info(sprintf('Site de démonstration démarré sur http://127.0.0.1:%d/.', $port));
        $this->line('Lancez ensuite : php artisan crawler:run --source=<ID de la source « Site de démonstration (local) »>');
        $this->line($pid !== ''
            ? 'Pour arrêter ce serveur : kill '.$pid
            : 'Pour arrêter ce serveur : terminer le processus php -S 127.0.0.1:'.$port);

        return self::SUCCESS;
    }
}
