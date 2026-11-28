<?php

declare(strict_types=1);

arch('php')->preset()->php()->ignoring('App\Tests');

arch('security')->preset()->security()->ignoring('App\Tests');

// Pest extends the test case classes, so they can't be final.
arch('strict')->preset()->strict()->ignoring('App\Tests');
