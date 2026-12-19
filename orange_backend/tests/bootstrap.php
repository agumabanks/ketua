<?php
require dirname(__DIR__).'/vendor/autoload.php';
// Also support a standalone PHPUnit PHAR on production-style --no-dev checkouts.
spl_autoload_register(function ($class) {
    if (str_starts_with($class, 'Tests\\')) {
        $file = __DIR__.'/'.str_replace('\\','/',substr($class,6)).'.php';
        if (is_file($file)) require $file;
    }
});
