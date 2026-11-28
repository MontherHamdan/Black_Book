<?php

namespace Tests\Feature;

use App\Models\BookType;
use App\Models\BookTypeSubMedia;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BookTypeSubMediaUploadTest extends TestCase
{
    private User $admin;
    private BookType $bookType;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->boolean('is_admin')->default(false);
            $table->string('role')->default('designer');
            $table->timestamps();
        });

        Schema::create('book_types', function (Blueprint $table) {
            $table->id();
            $table->string('image')->nullable();
            $table->string('name_en')->nullable();
            $table->string('name_ar')->nullable();
            $table->decimal('price', 10, 2)->default(0);
            $table->text('description_en')->nullable();
            $table->text('description_ar')->nullable();
            $table->boolean('question_enabled')->default(false);
            $table->string('question_text', 500)->nullable();
            $table->boolean('question_required')->default(false);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('book_type_sub_media', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('book_type_id');
            $table->string('media');
            $table->string('type');
            $table->timestamps();
        });

        Storage::fake('public');

        $this->admin = User::create([
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'password' => Hash::make('password'),
            'role' => User::ROLE_ADMIN,
            'is_admin' => true,
        ]);

        $this->bookType = BookType::create([
            'name_ar' => 'دفتر تخرج مع ستاند فاخر',
            'name_en' => 'Luxury Stand Book',
            'price' => 15,
        ]);
    }

    public function test_admin_can_upload_multiple_sub_media_images_at_once(): void
    {
        $files = [
            UploadedFile::fake()->image('photo.jpg'),
            UploadedFile::fake()->image('photo.jpg'),
            UploadedFile::fake()->image('photo3.png'),
        ];

        $this->actingAs($this->admin)
            ->post(route('book-type-sub-media.store'), [
                'book_type_id' => $this->bookType->id,
                'media' => $files,
                'type' => 'image',
            ])
            ->assertRedirect();

        $records = BookTypeSubMedia::where('book_type_id', $this->bookType->id)->get();
        $this->assertCount(3, $records);
        $this->assertSame(3, $records->pluck('media')->unique()->count());

        foreach ($records as $record) {
            $this->assertSame('image', $record->type);
            $relativePath = str_replace(url('storage') . '/', '', $record->media);
            Storage::disk('public')->assertExists($relativePath);
        }
    }

    public function test_single_file_upload_remains_supported(): void
    {
        $this->actingAs($this->admin)
            ->post(route('book-type-sub-media.store'), [
                'book_type_id' => $this->bookType->id,
                'media' => UploadedFile::fake()->image('single.webp'),
                'type' => 'image',
            ])
            ->assertRedirect();

        $this->assertSame(1, BookTypeSubMedia::count());
    }

    public function test_invalid_file_in_multiple_upload_is_rejected_without_saving_any_records(): void
    {
        $this->actingAs($this->admin)
            ->postJson(route('book-type-sub-media.store'), [
                'book_type_id' => $this->bookType->id,
                'media' => [
                    UploadedFile::fake()->image('valid.jpg'),
                    UploadedFile::fake()->create('bad.pdf', 10, 'application/pdf'),
                ],
                'type' => 'image',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('media.1');

        $this->assertSame(0, BookTypeSubMedia::count());
        $this->assertCount(0, Storage::disk('public')->allFiles('book_types/sub_media'));
    }
}
