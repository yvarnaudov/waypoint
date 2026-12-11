<?php

namespace Tests\Unit;

use App\Support\Geo;
use PHPUnit\Framework\TestCase;

class GeoTest extends TestCase
{
    public function test_the_same_point_is_zero_meters_away(): void
    {
        $this->assertSame(0.0, Geo::distanceMeters(42.6977, 23.3219, 42.6977, 23.3219));
    }

    public function test_one_degree_of_latitude_is_about_111_kilometers(): void
    {
        $this->assertEqualsWithDelta(111_195, Geo::distanceMeters(0, 0, 1, 0), 5);
    }

    public function test_one_degree_of_longitude_shrinks_with_latitude(): void
    {
        $equator = Geo::distanceMeters(0, 0, 0, 1);
        $sofia = Geo::distanceMeters(42.7, 23.3, 42.7, 24.3);

        $this->assertEqualsWithDelta(111_195, $equator, 5);
        $this->assertEqualsWithDelta($equator * cos(deg2rad(42.7)), $sofia, 200); // ~82 km at Sofia's latitude
    }

    public function test_it_is_symmetric(): void
    {
        $this->assertEqualsWithDelta(
            Geo::distanceMeters(42.6977, 23.3219, 42.1354, 24.7453),
            Geo::distanceMeters(42.1354, 24.7453, 42.6977, 23.3219),
            0.001,
        );
    }

    public function test_sofia_to_plovdiv_is_about_132_kilometers(): void
    {
        $this->assertEqualsWithDelta(132_000, Geo::distanceMeters(42.6977, 23.3219, 42.1354, 24.7453), 3_000);
    }

    public function test_short_distances_are_accurate_to_the_meter(): void
    {
        // 0.0001 degrees of latitude is 11.1 m.
        $this->assertEqualsWithDelta(11.12, Geo::distanceMeters(42.7, 23.3, 42.7001, 23.3), 0.05);
    }

    public function test_antipodal_points_do_not_blow_up(): void
    {
        $this->assertEqualsWithDelta(20_015_000, Geo::distanceMeters(0, 0, 0, 180), 1_000);
        $this->assertEqualsWithDelta(20_015_000, Geo::distanceMeters(90, 0, -90, 0), 1_000);
    }
}
