<?php
// Unit tests: themes (clusters) of the service categories. No database needed.

use PassGo\Clusters;

section('Themes (clusters): grouping and colours');

test('the five themes exist in a fixed order and a theme key is only valid if it is on the list', function () {
    assertSame(['identity', 'money', 'mobility', 'care', 'green'], array_keys(Clusters::ALL));
    assertTrue(Clusters::isValid('green'));
    foreach (['', 'GREEN', 'blue', 'green ', null, 5, ['green']] as $bad) {
        assertFalse(Clusters::isValid($bad), var_export($bad, true));
    }
});

test('the css class of a theme is fixed, and an unknown or missing theme gets the neutral one', function () {
    assertSame('cl-green', Clusters::cssClass('green'));
    assertSame('cl-none', Clusters::cssClass(null));
    assertSame('cl-none', Clusters::cssClass('"><script>'));
});

test('categories are grouped by theme in display order, empty themes are left out', function () {
    $cats = [
        ['id' => 1, 'name' => 'A', 'cluster' => 'green'],
        ['id' => 2, 'name' => 'B', 'cluster' => 'identity'],
        ['id' => 3, 'name' => 'C', 'cluster' => 'green'],
    ];
    $groups = Clusters::group($cats);
    assertSame(['identity', 'green'], array_keys($groups));
    assertSame([1, 3], array_column($groups['green']['categories'], 'id'));
    assertSame('Recycling & environment', $groups['green']['label']);
});

test('a category with no theme or an unknown one is not lost: it goes to a last group', function () {
    $groups = Clusters::group([
        ['id' => 1, 'name' => 'A', 'cluster' => null],
        ['id' => 2, 'name' => 'B'],
        ['id' => 3, 'name' => 'C', 'cluster' => 'purple'],
    ]);
    assertSame(['none'], array_keys($groups));
    assertSame(3, count($groups['none']['categories']));
});
