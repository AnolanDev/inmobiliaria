<?php

/*
 * The public layout shows dates in Bogotá time, like the rest of the site.
 */

it('shows the year of Bogotá in the footer, not the UTC one', function () {
    $this->travelTo(now()->setTimezone('America/Bogota')->setDate(2026, 12, 31)->setTime(23, 30));

    expect(now()->year)->toBe(2027);

    $this->get(route('home'))
        ->assertOk()
        ->assertSee('© 2026', false)
        ->assertDontSee('© 2027', false);
});
