<?php

declare(strict_types=1);

use App\Kernel;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\Filesystem\Filesystem;

require dirname(__DIR__) . '/vendor/autoload.php';

(new Dotenv())->bootEnv(dirname(__DIR__) . '/.env');

// Tests run without debug, like production, so the compiled container isn't refreshed on its own.
(new Filesystem())->remove(dirname(__DIR__) . '/var/cache/test');

/*
 * Creates the test database (the connection appends _test to the name) and brings it to the
 * latest migration, so `composer test` needs nothing set up beforehand.
 */
$kernel = new Kernel('test', false);
$kernel->boot();
$console = new Application($kernel);
$console->setAutoExit(false);

foreach ([
    ['command' => 'doctrine:database:create', '--if-not-exists' => true],
    ['command' => 'doctrine:migrations:migrate', '--no-interaction' => true, '--allow-no-migration' => true],
] as $command) {
    $output = new BufferedOutput();

    if ($console->run(new ArrayInput($command), $output) !== 0) {
        fwrite(STDERR, $output->fetch());

        exit(1);
    }
}

$kernel->shutdown();
