<?php
use Fg\Component\Fgsystemreport\Administrator\Helper\DiskHistoryHelper as D;

return [
    'stored folder list: the reserved key is taken out and returned separately' => function () {
        [$dirs, $excluded] = D::splitExcluded(['/a' => 10, '/b' => 5, '__excluded' => 700]);
        assertSame(['/a' => 10, '/b' => 5], $dirs);
        assertSame(700, $excluded);
    },
    'stored folder list: a snapshot of an older version has no such figure (null, not 0)' => function () {
        [$dirs, $excluded] = D::splitExcluded(['/a' => 10]);
        assertSame(['/a' => 10], $dirs);
        assertSame(null, $excluded);
        [, $zero] = D::splitExcluded(['__excluded' => 0]);
        assertSame(0, $zero);
    },
    'left-out folders: only the ones the scan skipped, by name' => function () {
        $r = D::leftOutFolders(
            ['/var/www/site/tmp', '/var/www/site/cache', '/var/www/site/administrator/cache', '/var/www/site/administrator/logs'],
            ['cache', 'tmp', 'logs'],
            '/var/www/site'
        );
        assertSame(['/var/www/site/tmp', '/var/www/site/cache', '/var/www/site/administrator/cache', '/var/www/site/administrator/logs'], $r);
        $only = D::leftOutFolders(['/var/www/site/tmp', '/var/www/site/cache'], ['tmp'], '/var/www/site');
        assertSame(['/var/www/site/tmp'], $only);
    },
    'left-out folders: a folder outside the site is always included, nested ones are dropped' => function () {
        $r = D::leftOutFolders(['/home/u/tmp', '/home/u/tmp/sub', '/var/www/site/logs', '/var/www/site/logs'], [], '/var/www/site');
        assertSame(['/home/u/tmp'], $r);
        assertSame([], D::leftOutFolders(['/var/www/site', ''], ['site'], '/var/www/site'));
    },
    'left-out folders: a path that only starts like the site folder is outside it' => function () {
        $r = D::leftOutFolders(['/var/www/site2/cache'], [], '/var/www/site');
        assertSame(['/var/www/site2/cache'], $r);
    },
];
