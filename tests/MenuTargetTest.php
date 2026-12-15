<?php
use Fg\Component\Fgsystemreport\Administrator\Helper\MenuTargetHelper as M;

return [
    'menu link: articles and categories are recognised, everything else is not' => function () {
        assertSame(['type' => 'article', 'id' => 12], M::parseTarget('index.php?option=com_content&view=article&id=12'));
        assertSame(['type' => 'article', 'id' => 12], M::parseTarget('index.php?option=com_content&view=article&id=12:alias&catid=3'));
        assertSame(['type' => 'category', 'id' => 5], M::parseTarget('index.php?option=com_content&view=category&layout=blog&id=5'));
        assertSame(['type' => 'category', 'id' => 7], M::parseTarget('index.php?option=com_content&view=categories&id=7'));
        assertSame(null, M::parseTarget('index.php?option=com_content&view=categories&id=0'));
        assertSame(null, M::parseTarget('index.php?option=com_content&view=categories&id=1'));
        assertSame(null, M::parseTarget('index.php?option=com_content&view=featured'));
        assertSame(null, M::parseTarget('index.php?option=com_content&view=article'));
        assertSame(null, M::parseTarget('index.php?option=com_contact&view=contact&id=3'));
        assertSame(null, M::parseTarget(''));
    },
    'menu link: ampersands written as &amp; are read too' => function () {
        assertSame(['type' => 'article', 'id' => 4], M::parseTarget('index.php?option=com_content&amp;view=article&amp;id=4'));
    },
    'target state: missing, trashed and unpublished are problems, archived and published are not' => function () {
        assertSame('article_missing', M::problem('article', null));
        assertSame('article_trashed', M::problem('article', -2));
        assertSame('article_unpublished', M::problem('article', 0));
        assertSame('', M::problem('article', 1));
        assertSame('', M::problem('article', 2));
        assertSame('category_trashed', M::problem('category', -2));
        assertSame('category_unpublished', M::problem('category', 0));
    },
    'menu problems: only the broken items are listed, with the reason and the target' => function () {
        $items = [
            ['id' => 1, 'title' => 'Home', 'link' => 'index.php?option=com_content&view=article&id=10'],
            ['id' => 2, 'title' => 'Old', 'link' => 'index.php?option=com_content&view=article&id=11'],
            ['id' => 3, 'title' => 'Gone', 'link' => 'index.php?option=com_content&view=article&id=99'],
            ['id' => 4, 'title' => 'Blog', 'link' => 'index.php?option=com_content&view=category&layout=blog&id=5'],
            ['id' => 5, 'title' => 'Hidden', 'link' => 'index.php?option=com_content&view=category&id=6'],
            ['id' => 6, 'title' => 'Featured', 'link' => 'index.php?option=com_content&view=featured'],
        ];
        $r = M::findProblems($items, [10 => 1, 11 => -2], [5 => 1, 6 => 0]);
        assertSame(3, count($r));
        assertSame(['menu' => 2, 'title' => 'Old', 'reason' => 'article_trashed', 'target' => 11], $r[0]);
        assertSame('article_missing', $r[1]['reason']);
        assertSame('category_unpublished', $r[2]['reason']);
        assertSame([], M::findProblems([], [], []));
    },
];
