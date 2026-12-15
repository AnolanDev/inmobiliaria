<?php

namespace App\Actions\Advisors;

use App\Models\Advisor;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/**
 * Marks an advisor as featured on the advisors page, or removes the mark.
 * At most Advisor::MAX_FEATURED: the mark is a slot from 1 to 3, unique and
 * checked by the database, so it never holds a fourth. The slot orders
 * nothing (the page follows the manual order). A private advisor can be
 * featured: it takes a slot but never shows on the site. updated_at stays.
 */
class SetAdvisorFeatured
{
    /**
     * @throws ValidationException 'featured': no slot is free, or another administrator took it meanwhile
     */
    public function handle(Advisor $advisor, bool $featured): void
    {
        if (! $featured) {
            Advisor::query()->whereKey($advisor->id)->toBase()->update(['featured_slot' => null]);

            return;
        }

        if (Advisor::query()->whereKey($advisor->id)->value('featured_slot') !== null) {
            return;
        }

        $taken = array_map('intval', Advisor::query()->whereNotNull('featured_slot')->pluck('featured_slot')->all());
        $free = array_values(array_diff(range(1, Advisor::MAX_FEATURED), $taken))[0] ?? null;

        if ($free === null) {
            throw ValidationException::withMessages([
                'featured' => __('There are already :max featured advisors: remove one before featuring another.', ['max' => Advisor::MAX_FEATURED]),
            ]);
        }

        try {
            Advisor::query()->whereKey($advisor->id)->whereNull('featured_slot')->toBase()->update(['featured_slot' => $free]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'featured' => __('Another administrator just changed the featured advisors. Please try again.'),
            ]);
        }
    }
}
