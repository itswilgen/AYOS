<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Concerns\BuildsMarketplace;
use Tests\TestCase;

/**
 * Request and chat photos: cleaned, limited in size, and limited per account.
 */
class PhotoSafetyTest extends TestCase
{
    use BuildsMarketplace, RefreshDatabase;

    private User $customer;

    private int $providerId;

    private int $locationId;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seedMarketplaceReferenceData();
        $this->providerId = $this->approvedProvider(User::factory()->create());
        $this->customer = User::factory()->create();
        $this->locationId = $this->actingAs($this->customer)->postJson('/api/me/service-locations', ['label' => 'Home', 'region_code' => '0700000000',
            'province_code' => '0704600000', 'city_municipality_code' => '0704622000', 'barangay_code' => '0704622009', 'address_line' => '1 Rizal Street'])->json('data.id');
    }

    public function test_a_request_photo_is_stored_without_the_hidden_data_a_phone_adds(): void
    {
        $this->sendRequest([$this->photoWithLocation()])->assertCreated();

        $path = (string) DB::table('service_request_photos')->value('image_path');
        $stored = Storage::disk('local')->get($path);
        $this->assertStringEndsWith('.webp', $path);
        $this->assertSame('image/webp', (new \finfo(FILEINFO_MIME_TYPE))->buffer($stored));
        $this->assertStringNotContainsString('GPS-SECRET', $stored);
    }

    public function test_a_small_file_that_unpacks_into_a_huge_picture_is_refused_and_no_request_is_left_behind(): void
    {
        $this->sendRequest([UploadedFile::fake()->image('ok.jpg', 40, 40), $this->hugePng()])->assertUnprocessable()->assertJsonValidationErrors('photos');

        $this->assertDatabaseCount('service_requests', 0);
        $this->assertSame([], Storage::disk('local')->allFiles('service-requests'));
    }

    public function test_an_account_can_keep_a_limited_number_of_photos(): void
    {
        config(['filesystems.photos_per_account' => 2]);
        $this->sendRequest([UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')])->assertCreated();
        $this->sendRequest([UploadedFile::fake()->image('c.jpg')])->assertUnprocessable()->assertJsonValidationErrors('photos');
        $this->sendRequest([])->assertCreated();

        $conversation = $this->actingAs($this->customer)->postJson('/api/conversations', ['providerId' => $this->providerId])->assertSuccessful()->json('id');
        $this->actingAs($this->customer)->post("/api/conversations/{$conversation}/messages", ['image' => UploadedFile::fake()->image('d.jpg')], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('image');
    }

    public function test_one_person_can_send_at_most_30_requests_a_day(): void
    {
        for ($sent = 0; $sent < 30; $sent++) {
            $this->sendRequest([])->assertCreated();
            $this->travel(1)->minutes();
        }
        $this->sendRequest([])->assertTooManyRequests();
    }

    /** @param list<UploadedFile> $photos */
    private function sendRequest(array $photos): TestResponse
    {
        return $this->actingAs($this->customer)->post('/api/customer/requests', ['providerId' => $this->providerId, 'category' => 'electrical', 'serviceLocationId' => $this->locationId,
            'description' => 'Please repair the kitchen outlet.', 'preferredAt' => now()->addDays(2)->toIso8601String(), 'photos' => $photos], ['Accept' => 'application/json']);
    }

    /** A JPEG with an extra "APP1" block, where phones keep the GPS position. */
    private function photoWithLocation(): UploadedFile
    {
        $photo = UploadedFile::fake()->image('phone.jpg', 60, 40);
        $jpeg = (string) file_get_contents($photo->getRealPath());
        $block = "Exif\0\0GPS-SECRET";

        return UploadedFile::fake()->createWithContent('phone.jpg', substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($block) + 2).$block.substr($jpeg, 2));
    }

    /** A valid PNG header that claims 20,000 x 20,000 pixels, with almost no data behind it. */
    private function hugePng(): UploadedFile
    {
        $chunk = fn (string $type, string $data): string => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));

        return UploadedFile::fake()->createWithContent('huge.png', "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NNCCCCC', 20000, 20000, 8, 2, 0, 0, 0))
            .$chunk('IDAT', (string) gzcompress(str_repeat("\0", 1000))).$chunk('IEND', ''));
    }
}
