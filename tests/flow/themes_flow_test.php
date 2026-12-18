<?php
// HTTP tests of the themed menu, the filters and the home page tiles.

section('Flows: themed menu, filters and home tiles');

test('the first screen shows only the five themes, each with its colour, and no service cards', function () {
    $b = new Browser($GLOBALS['BASE']);
    $r = $b->get('services.php');
    foreach (['cl-identity', 'cl-money', 'cl-mobility', 'cl-care', 'cl-green'] as $class) {
        assertContains('cluster-tile ' . $class, $r['body']);
    }
    assertSame(5, substr_count($r['body'], 'class="cluster-tile '));
    assertContains('Recycling &amp; environment', $r['body']);
    assertContains('6 services', $r['body']);
    assertNotContains('service-card', $r['body']);
    assertNotContains('services found', $r['body']);
    assertNotContains('Drop off containers at a staffed point', $r['body']);
});

test('a theme page lists its own services (at least 5), in the colour of the theme, with a way back', function () {
    $b = new Browser($GLOBALS['BASE']);
    foreach (['identity', 'money', 'mobility', 'care', 'green'] as $key) {
        $r = $b->get('services.php?cluster=' . $key);
        assertTrue(preg_match('/(\d+) services found/', $r['body'], $m) === 1, $key);
        assertTrue((int) $m[1] >= 5, "$key has {$m[1]} services");
        assertContains('cluster-title cl-' . $key, $r['body']);
        assertContains('All themes', $r['body']);
    }
    $g = $b->get('services.php?cluster=green');
    assertContains('6 services found', $g['body']);
    assertContains('Drop off containers at a staffed point', $g['body']);
    assertContains('Report illegal dumping', $g['body']);
    assertNotContains('Apply for a passport', $g['body']);
    assertNotContains('class="chip', $g['body']);
});

test('the booking filter keeps the theme and the search, and "Clear filters" goes back to the whole theme', function () {
    $b = new Browser($GLOBALS['BASE']);
    $r = $b->get('services.php?cluster=green&booking=none');
    assertContains('5 services found', $r['body']);
    assertNotContains('Drop off containers at a staffed point', $r['body']);
    assertContains('cluster=green', html_entity_decode($r['body']));
    assertContains('Clear filters', $r['body']);
    $all = $b->get('services.php?cluster=green');
    assertNotContains('Clear filters', $all['body']);
});

test('a search looks in every theme and has a way back to the themes', function () {
    $b = new Browser($GLOBALS['BASE']);
    $r = $b->get('services.php?q=certificate');
    assertContains('Request a criminal record certificate', $r['body']);
    assertContains('Residence certificate', $r['body']);
    assertContains('All themes', $r['body']);
});

test('a strange theme or booking value is ignored, and never shown back', function () {
    $b = new Browser($GLOBALS['BASE']);
    $r = $b->get('services.php?cluster=%22%3E%3Cscript%3Ealert(1)%3C/script%3E&booking=%3Cb%3Ex');
    assertSame(200, $r['status']);
    assertContains('cluster-tile', $r['body']);   // back to the first screen
    assertNotContains('<script>alert(1)', $r['body']);
    assertNotContains('<b>x', $r['body']);
});

test('a service that needs no documents has no guide button, no checklist, and its guide page leads back to the service', function () {
    $b = new Browser($GLOBALS['BASE']);
    $id = service_id_by_name('Request a green-waste bin');
    $r = $b->get('service.php?id=' . $id);
    assertSame(200, $r['status']);
    assertNotContains('Start guide', $r['body']);
    assertNotContains('Documents you need', $r['body']);
    assertContains('Nothing to prepare', $r['body']);
    $g = $b->get('guide.php?id=' . $id);
    assertSame(200, $g['status']);
    assertContains('Request a green-waste bin', $g['body']);
    assertNotContains('Guide:', $g['body']);
    $with = $b->get('service.php?id=' . service_id_by_name('Request a criminal record certificate'));
    assertContains('Start guide', $with['body']);
    assertContains('Documents you need', $with['body']);
});

test('the guide shortcut only lists services that have a guide', function () {
    $b = new Browser($GLOBALS['BASE']);
    $r = $b->get('services.php?go=guide&q=waste');
    assertNotContains('Request a green-waste bin', $r['body']);
    $d = $b->get('services.php?go=documents&q=certificate');
    assertContains('Request a criminal record certificate', $d['body']);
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
