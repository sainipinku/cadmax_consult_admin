<?php

namespace Tests\Unit\Api;

use App\Http\Controllers\Api\Member\ProfileController;
use App\Models\Member;
use App\Services\GeocodingService;
use App\Services\Performance\ReferenceCatalogCache;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\TestCase;

class MemberProfileControllerUnitTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Ensure this unit test never opens any database connection.
        config([
            'database.default' => 'disabled_for_unit_test',
            'database.connections' => [],
        ]);

        $this->app->instance(ReferenceCatalogCache::class, new class extends ReferenceCatalogCache
        {
            public function departmentsById(): array
            {
                return [];
            }

            public function designationsById(): array
            {
                return [];
            }

            public function systemRoles(): array
            {
                return [
                    'by_id' => [
                        1 => ['id' => 1, 'name' => 'Member', 'slug' => 'member'],
                    ],
                    'id_by_slug' => ['member' => 1],
                    'super_admin_ids' => [2],
                    'admin_only_ids' => [3, 9],
                    'all_admin_ids' => [2, 3, 9],
                ];
            }

            public function constructionRoles(): array
            {
                return [
                    'by_id' => [],
                    'by_slug' => [],
                    'driver_ids' => [],
                ];
            }

            public function deleteApprovalRequestsMap(): array
            {
                return [];
            }

            public function companyNamesById(): array
            {
                return [];
            }

            public function publicBaseUrl(): string
            {
                return 'http://localhost';
            }
        });
    }

    protected function tearDown(): void
    {
        unset($_FILES['image']);
        Mockery::close();
        parent::tearDown();
    }

    private function makeInMemoryMember(array $attributes = []): Member
    {
        $member = new class extends Member
        {
            protected $dateFormat = 'Y-m-d H:i:s';

            public array $savedPayloads = [];

            public function save(array $options = []): bool
            {
                $this->savedPayloads[] = $this->getAttributes();

                return true;
            }

            public function fresh($with = [])
            {
                return $this;
            }
        };

        $member->exists = false;
        $member->forceFill(array_merge([
            'id' => 101,
            'uuid' => '11111111-1111-1111-1111-111111111111',
            'name' => 'Initial Member',
            'phone' => '9876543210',
            'roles' => [1],
            'candidate_profile' => [
                'education' => [['degree' => 'B.Tech']],
            ],
        ], $attributes));

        return $member;
    }

    private function callUpdate(Request $request, Member $member, GeocodingService $geocodingService)
    {
        $this->app->instance('request', $request);
        $request->setUserResolver(static fn () => $member);
        $this->app->instance(GeocodingService::class, $geocodingService);

        return $this->app->call([new ProfileController(), 'update'], [
            'request' => $request,
        ]);
    }

    public function test_update_succeeds_without_location_and_does_not_call_geocoding_service(): void
    {
        $member = $this->makeInMemoryMember();

        $geocoding = Mockery::mock(GeocodingService::class);
        $geocoding->shouldNotReceive('reverseGeocodeResult');
        $geocoding->shouldNotReceive('geocodeAddress');

        $request = Request::create('/api/profile', 'PUT', [
            'name' => 'Updated Member',
            'dob' => '1995-05-10',
            'gender' => 'male',
            'job_title' => 'Site Engineer',
            'overview' => 'Experienced civil engineer',
            'is_fresher' => false,
            'experience' => '5 years',
            'skills' => ['AutoCAD', 'Surveying'],
        ]);

        $response = $this->callUpdate($request, $member, $geocoding);

        $this->assertSame(200, $response->getStatusCode());
        $payload = $response->getData(true);
        $this->assertTrue($payload['success']);
        $this->assertSame('Updated Member', $payload['member']['name']);
        $this->assertSame('1995-05-10', $payload['member']['dob']);
        $this->assertSame('male', $payload['member']['gender']);
        $this->assertSame('Site Engineer', $member->candidate_profile['job_title']);
        $this->assertSame('Experienced civil engineer', $member->candidate_profile['overview']);
        $this->assertFalse($member->candidate_profile['is_fresher']);
        $this->assertSame('5 years', $member->candidate_profile['experience_label']);
        $this->assertSame(['AutoCAD', 'Surveying'], $member->candidate_profile['skills']);
        $this->assertSame([['degree' => 'B.Tech']], $member->candidate_profile['education']);
    }

    public function test_update_reverse_geocodes_when_coordinates_are_provided(): void
    {
        $member = $this->makeInMemoryMember();

        $geocoding = Mockery::mock(GeocodingService::class);
        $geocoding->shouldReceive('reverseGeocodeResult')
            ->once()
            ->with(19.07609, 72.877426)
            ->andReturn([
                'formatted_address' => 'Mumbai, Maharashtra, India',
            ]);
        $geocoding->shouldNotReceive('geocodeAddress');

        $request = Request::create('/api/profile', 'PUT', [
            'latitude' => '19.0760901',
            'longitude' => '72.8774264',
        ]);

        $response = $this->callUpdate($request, $member, $geocoding);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(19.07609, $member->latitude);
        $this->assertSame(72.877426, $member->longitude);
        $this->assertSame('Mumbai, Maharashtra, India', $member->current_address);
    }

    public function test_update_forward_geocodes_when_current_address_is_provided_without_coordinates(): void
    {
        $member = $this->makeInMemoryMember();

        $geocoding = Mockery::mock(GeocodingService::class);
        $geocoding->shouldNotReceive('reverseGeocodeResult');
        $geocoding->shouldReceive('geocodeAddress')
            ->once()
            ->with('Pune, India')
            ->andReturn([
                'latitude' => 18.5204301,
                'longitude' => 73.8567437,
                'formatted_address' => 'Pune, Maharashtra, India',
            ]);

        $request = Request::create('/api/profile', 'PUT', [
            'current_address' => 'Pune, India',
        ]);

        $response = $this->callUpdate($request, $member, $geocoding);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(18.52043, $member->latitude);
        $this->assertSame(73.856744, $member->longitude);
        $this->assertSame('Pune, Maharashtra, India', $member->current_address);
    }

    public function test_update_forward_geocodes_from_location_when_current_address_and_coordinates_are_omitted(): void
    {
        $member = $this->makeInMemoryMember();

        $geocoding = Mockery::mock(GeocodingService::class);
        $geocoding->shouldNotReceive('reverseGeocodeResult');
        $geocoding->shouldReceive('geocodeAddress')
            ->once()
            ->with('Bengaluru, Karnataka')
            ->andReturn([
                'latitude' => 12.9715987,
                'longitude' => 77.5945627,
                'formatted_address' => 'Bengaluru, Karnataka, India',
            ]);

        $request = Request::create('/api/profile', 'PUT', [
            'location' => 'Bengaluru, Karnataka',
        ]);

        $response = $this->callUpdate($request, $member, $geocoding);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(12.971599, $member->latitude);
        $this->assertSame(77.594563, $member->longitude);
        $this->assertSame('Bengaluru, Karnataka, India', $member->current_address);
        $this->assertSame('Bengaluru, Karnataka', $member->candidate_profile['location']);
    }

    public function test_update_stores_uploaded_image_and_deletes_previous_image(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('members/old-avatar.jpg', 'old-bytes');

        $member = $this->makeInMemoryMember([
            'image' => 'members/old-avatar.jpg',
        ]);

        $geocoding = Mockery::mock(GeocodingService::class);
        $geocoding->shouldNotReceive('reverseGeocodeResult');
        $geocoding->shouldNotReceive('geocodeAddress');

        $file = UploadedFile::fake()->image('avatar.jpg');
        $request = Request::create('/api/profile', 'PUT', [
            'name' => 'With Photo',
        ], [], [
            'image' => $file,
        ]);

        $response = $this->callUpdate($request, $member, $geocoding);

        $this->assertSame(200, $response->getStatusCode());
        Storage::disk('public')->assertMissing('members/old-avatar.jpg');
        $this->assertNotNull($member->image);
        $this->assertStringStartsWith('members/', $member->image);
        Storage::disk('public')->assertExists($member->image);
    }

    public function test_update_throws_validation_exception_when_php_upload_error_occurs(): void
    {
        $member = $this->makeInMemoryMember();

        $geocoding = Mockery::mock(GeocodingService::class);
        $geocoding->shouldNotReceive('reverseGeocodeResult');
        $geocoding->shouldNotReceive('geocodeAddress');

        $_FILES['image'] = [
            'name' => 'huge.jpg',
            'type' => 'image/jpeg',
            'tmp_name' => '',
            'error' => UPLOAD_ERR_INI_SIZE,
            'size' => 0,
        ];

        $request = Request::create('/api/profile', 'PUT', [
            'name' => 'Upload Fail',
        ]);

        $this->expectException(ValidationException::class);

        $this->callUpdate($request, $member, $geocoding);
    }
}
