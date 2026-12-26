<?php

$preloadFiles = glob(dirname(__DIR__).'/var/cache/prod/*.preload.php');
foreach (\is_array($preloadFiles) ? $preloadFiles : [] as $file) {
    require $file;
}
