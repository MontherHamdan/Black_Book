<?php

namespace Tests\Feature;

use App\Models\CustomDesignUpload;
use App\Models\Order;
use App\Models\User;
use App\Models\UserImage;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\CustomDesignTestSchema;
use Tests\TestCase;

class OriginalImageUploadTest extends TestCase
{
    use CustomDesignTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createDesignTestSchema();
        (require database_path('migrations/2024_12_05_091918_create_user_images_table.php'))->up();
        Storage::fake('public');
        Storage::fake('local');
    }

    private function originalPng(): UploadedFile
    {
        $image = UploadedFile::fake()->image('original.png', 3200, 1800);
        $bytes = file_get_contents($image->getPathname());
        $chunk = static function (string $type, string $data): string {
            return pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
        };
        // Valid 300 DPI metadata and a large text chunk exceed the old compression
        // threshold. Both must survive alongside the full pixel dimensions.
        $metadata = $chunk('pHYs', pack('NNC', 11811, 11811, 1))
            .$chunk('tEXt', "Description\0".str_repeat('Original print metadata. ', 230000));
        $image = UploadedFile::fake()->createWithContent('original.png', substr($bytes, 0, 33).$metadata.substr($bytes, 33));

        return $image;
    }

    private function assertOriginalStored(string $original, string $stored): void
    {
        $this->assertSame(strlen($original), strlen($stored));
        $this->assertSame(hash('sha256', $original), hash('sha256', $stored));
        $this->assertSame(getimagesizefromstring($original), getimagesizefromstring($stored));
    }

    public function test_single_image_preserves_full_dimensions_dpi_metadata_and_bytes(): void
    {
        $file = $this->originalPng();
        $original = file_get_contents($file->getPathname());
        $this->assertGreaterThan(5 * 1024 * 1024, strlen($original));
        $response = $this->post('/api/v1/user_upload_image', ['image' => $file], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('success', true)->assertJsonPath('type', 'single');

        $stored = Storage::disk('public')->get('user_images/'.$response->json('data.image_name'));
        $this->assertOriginalStored($original, $stored);
        $this->assertSame(3200, getimagesizefromstring($stored)[0]);
    }

    public function test_multiple_images_keep_each_original_format_and_bytes_in_order(): void
    {
        $files = [$this->originalPng()];
        foreach (['jpeg', 'gif', 'webp'] as $format) {
            $files[] = UploadedFile::fake()->image('original.'.$format, 3200, 64);
        }
        $originals = array_map(fn ($file) => file_get_contents($file->getPathname()), $files);
        $response = $this->post('/api/v1/user_upload_image', ['images' => $files], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('type', 'multiple')->assertJsonCount(4, 'data');

        foreach ($response->json('data') as $index => $image) {
            $stored = Storage::disk('public')->get('user_images/'.$image['image_name']);
            $this->assertOriginalStored($originals[$index], $stored);
            $this->assertSame($files[$index]->getClientOriginalExtension(), pathinfo($image['image_name'], PATHINFO_EXTENSION));
        }
    }

    public function test_decoration_and_gift_uploads_store_and_serve_exact_originals(): void
    {
        foreach (['decoration', 'gift'] as $purpose) {
            $file = $this->originalPng();
            $original = file_get_contents($file->getPathname());
            $response = $this->post('/api/v1/custom-designs', [
                'purpose' => $purpose,
                'upload_token' => (string) Str::uuid(),
                'file' => $file,
            ], ['Accept' => 'application/json'])->assertCreated();

            $upload = CustomDesignUpload::findOrFail($response->json('data.id'));
            $this->assertOriginalStored($original, Storage::disk('local')->get($upload->path));
            $this->get($response->json('data.preview_url'))->assertOk()->assertStreamedContent($original);

            $order = Order::create(['custom_'.$purpose.'_upload_id' => $upload->id]);
            $this->actingAs((new User)->forceFill(['id' => 123, 'role' => 'admin']));
            $this->get(route('orders.customerDesign', [$order, $purpose]))
                ->assertOk()->assertDownload('original.png')->assertStreamedContent($original);
        }
    }

    public function test_back_and_additional_zip_downloads_preserve_originals_over_five_mb(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->json('additional_image_id')->nullable());
        $previousStorage = $this->app->storagePath();
        $testStorage = $previousStorage.'/framework/testing/original-download-'.Str::uuid();
        $this->app->useStoragePath($testStorage);
        Storage::set('public', Storage::build(['driver' => 'local', 'root' => storage_path('app/public')]));

        try {
            $png = $this->originalPng();
            $jpeg = UploadedFile::fake()->image('original.jpeg', 3200, 1800);
            $jpegBytes = file_get_contents($jpeg->getPathname());
            // Valid JPEG comment segments exercise preservation of large files and metadata.
            $comment = str_repeat('Original JPEG metadata. ', 2700);
            $segments = str_repeat("\xff\xfe".pack('n', strlen($comment) + 2).$comment, 82);
            $jpeg = UploadedFile::fake()->createWithContent('original.jpeg', substr($jpegBytes, 0, 2).$segments.substr($jpegBytes, 2));
            $originals = array_map(fn ($file) => file_get_contents($file->getPathname()), [$png, $jpeg]);
            foreach ($originals as $bytes) {
                $this->assertGreaterThan(5 * 1024 * 1024, strlen($bytes));
            }
            $uploaded = $this->post('/api/v1/user_upload_image', ['images' => [$png, $jpeg]], ['Accept' => 'application/json'])
                ->assertOk()->assertJsonCount(2, 'data')->json('data');
            $ids = array_column($uploaded, 'image_id');
            $order = Order::create(['back_image_ids' => $ids, 'additional_image_id' => $ids]);
            $this->actingAs((new User)->forceFill(['id' => 123, 'role' => 'admin']));

            foreach (['orders.backImages.download', 'orders.additionalImages.download'] as $route) {
                $response = $this->get(route($route, $order))->assertOk()->assertDownload();
                $zip = new \ZipArchive;
                $this->assertTrue($zip->open($response->baseResponse->getFile()->getPathname()));
                try {
                    $this->assertSame(2, $zip->numFiles);
                    foreach ($uploaded as $index => $image) {
                        $this->assertOriginalStored($originals[$index], $zip->getFromName($image['image_name']));
                    }
                } finally {
                    $zip->close();
                }
            }
        } finally {
            $this->app->useStoragePath($previousStorage);
            File::deleteDirectory($testStorage);
        }
    }

    public function test_files_over_the_existing_limit_are_rejected_without_saving_a_reduced_copy(): void
    {
        $file = UploadedFile::fake()->image('large.png')->size(20481);
        $this->post('/api/v1/user_upload_image', ['images' => [$file]], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('images.0');
        $this->assertSame(0, UserImage::count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }
}
