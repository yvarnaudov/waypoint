<?php

namespace App\Support;

/** Where a phone says it is when it scans. Used once to judge the scan; the coordinates are never stored. */
final readonly class Position
{
    public function __construct(
        public float $lat,
        public float $lon,
        /** The phone's own estimate of its error, in meters (the radius of the circle it is probably inside). */
        public ?float $accuracy = null,
    ) {
    }
}
