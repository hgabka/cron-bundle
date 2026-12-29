<?php

// A console of the tests: the command says what the job does.
//   ok      writes a line and ends well      fail    writes a line and exits with 3
//   slow    sleeps 5 seconds                 env     writes the run the runner gave the process
$command = $argv[1] ?? '';

switch ($command) {
    case 'ok':
        echo "all fine\n";
        exit(0);
    case 'fail':
        fwrite(\STDERR, "it broke\n");
        exit(3);
    case 'slow':
        sleep(5);
        exit(0);
    case 'env':
        echo 'run=' . getenv('HGABKA_CRON_RUN') . "\n";
        exit(0);
}

exit(64);
