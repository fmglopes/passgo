<?php
// HTTP tests of the themed menu, the filters and the home page tiles.

section('Flows: themed menu, filters and home tiles');

test('the menu is grouped by theme and every theme has its own colour class', function () {
    $b = new Browser($GLOBALS['BASE']);
    $r = $b->get('services.php');
    foreach (['cl-identity', 'cl-money', 'cl-mobility', 'cl-care', 'cl-green'] as $class) {
        assertContains('theme ' . $class, $r['body']);
    }
    assertContains('Recycling &amp; environment', $r['body']);
    assertContains('17 services found', $r['body']);
});

test('choosing a recycling category marks it as selected inside the turquoise group, with a tick-style state', function () {
    $b = new Browser($GLOBALS['BASE']);
    $id = test_pdo()->query("SELECT id FROM categories WHERE name = 'Recycling & deposit'")->fetchColumn();
    $r = $b->get('services.php?category=' . $id);
    assertTrue(preg_match('#<div class="theme cl-green".*?</div>\s*</div>#s', $r['body'], $m) === 1, 'turquoise group found');
    assertTrue(preg_match('#class="chip is-active"[^>]*aria-current="true">Recycling &amp; deposit#', $m[0]) === 1, 'selected chip is in the green group');
    assertContains('2 services found', $r['body']);
    assertContains('Drop off containers at a staffed point', $r['body']);
    assertNotContains('Apply for a passport', $r['body']);
});

test('choosing a whole theme lists all its services and highlights the theme', function () {
    $b = new Browser($GLOBALS['BASE']);
    $r = $b->get('services.php?cluster=green');
    assertContains('4 services found', $r['body']);
    assertContains('Report illegal dumping', $r['body']);
    assertContains('class="theme-label is-active"', $r['body']);
    assertContains('Clear filters', $r['body']);
});

test('the booking filter keeps the theme and the search, and "Clear filters" resets everything', function () {
    $b = new Browser($GLOBALS['BASE']);
    $r = $b->get('services.php?cluster=green&booking=none');
    assertContains('3 services found', $r['body']);
    assertNotContains('Drop off containers at a staffed point', $r['body']);
    assertContains('cluster=green', html_entity_decode($r['body']));
    $all = $b->get('services.php');
    assertNotContains('Clear filters', $all['body']);
});

test('a strange theme or booking value is ignored and never shown back', function () {
    $b = new Browser($GLOBALS['BASE']);
    $r = $b->get('services.php?cluster=%22%3E%3Cscript%3Ealert(1)%3C/script%3E&booking=%3Cb%3Ex');
    assertSame(200, $r['status']);
    assertContains('17 services found', $r['body']);
    assertNotContains('<script>alert(1)', $r['body']);
    assertNotContains('<b>x', $r['body']);
});

test('cards carry the colour of their theme, and the machine lookup says it has live data', function () {
    $b = new Browser($GLOBALS['BASE']);
    $r = $b->get('services.php?q=deposit-return');
    assertContains('service-card cl-green', $r['body']);
    assertContains('Live data', $r['body']);
    $p = $b->get('services.php?q=passport');
    assertContains('service-card cl-identity', $p['body']);
    assertNotContains('Live data', $p['body']);
});

test('the service page shows its theme tag', function () {
    $b = new Browser($GLOBALS['BASE']);
    $r = $b->get('service.php?id=' . service_id_by_name('Report illegal dumping'));
    assertContains('theme-tag cl-green', $r['body']);
    assertContains('Waste &amp; environment', $r['body']);
});

test('the home page offers the five themes', function () {
    $b = new Browser($GLOBALS['BASE']);
    $r = $b->get('index.php');
    assertContains('Browse by theme', $r['body']);
    assertContains('services.php?cluster=green', $r['body']);
    assertContains('Recycling &amp; environment', $r['body']);
    $theme = $b->get('services.php?cluster=money');
    assertContains('Start working as self-employed', $theme['body']);
});

test('the new services have working pages and guides', function () {
    $b = new Browser($GLOBALS['BASE']);
    foreach (['Register a birth', 'Get your contribution statement', 'Request bulky-waste collection'] as $name) {
        $id = service_id_by_name($name);
        assertSame(200, $b->get('service.php?id=' . $id)['status'], $name);
        assertContains('Step-by-step guide', $b->get('guide.php?id=' . $id)['body'], $name);
    }
});

test('the stylesheet address carries a version, so a browser never keeps an old copy after an update', function () {
    $b = new Browser($GLOBALS['BASE']);
    $r = $b->get('services.php');
    assertTrue(preg_match('#assets/css/app\.css\?v=(\d+)#', $r['body'], $m) === 1, 'css link has ?v=');
    assertTrue((int) $m[1] > 1700000000, 'version is a file time');
    $css = $b->get('assets/css/app.css?v=' . $m[1]);
    assertSame(200, $css['status']);
    assertContains('.cl-green', $css['body']);
});
