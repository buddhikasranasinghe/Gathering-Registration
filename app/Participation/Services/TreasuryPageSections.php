<?php

declare(strict_types=1);

namespace App\Participation\Services;

use Illuminate\Http\Request;

final class TreasuryPageSections
{
    private const MAIN_SECTIONS = ['overview', 'batches', 'participants', 'handovers', 'activity'];

    private const BATCH_SECTIONS = ['overview', 'participants', 'handovers'];

    public function main(Request $request): string
    {
        return $this->resolve($request, self::MAIN_SECTIONS);
    }

    public function batch(Request $request): string
    {
        return $this->resolve($request, self::BATCH_SECTIONS);
    }

    public function handoverDirection(Request $request): string
    {
        $direction = $request->string('direction')->toString();

        return in_array($direction, ['send', 'receive'], true) ? $direction : 'send';
    }

    /**
     * @param  array<int, string>  $sections
     */
    private function resolve(Request $request, array $sections): string
    {
        $section = $request->string('section')->toString();

        if (in_array($section, $sections, true)) {
            return $section;
        }

        // Older links used ?tab=attention|settled to select the participant list.
        if ($request->has('tab') && in_array('participants', $sections, true)) {
            return 'participants';
        }

        return $sections[0];
    }
}
