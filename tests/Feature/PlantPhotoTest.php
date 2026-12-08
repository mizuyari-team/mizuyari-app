<?php

namespace Tests\Feature;

use App\Models\Plant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PlantPhotoTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 中身がテキストなのに拡張子だけ .jpg のファイル。
     * fake() は拡張子から種類を決めてしまうため、実ファイルで偽装を再現する。
     */
    private static function spoofedJpg(): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'spoof');
        file_put_contents($path, 'this is not an image');

        return new UploadedFile($path, 'plant.jpg', 'image/jpeg', null, true);
    }

    /** @return array<string, array{0: callable(): UploadedFile}> */
    public static function invalidPhotos(): array
    {
        return [
            'gif' => [fn () => UploadedFile::fake()->image('plant.gif', 24, 24)],
            'webp' => [fn () => UploadedFile::fake()->image('plant.webp', 24, 24)],
            'bmp' => [fn () => UploadedFile::fake()->image('plant.bmp', 24, 24)],
            'pdf' => [fn () => UploadedFile::fake()->create('plant.pdf', 10, 'application/pdf')],
            'text file renamed to jpg' => [fn () => self::spoofedJpg()],
            'over 5MB png' => [fn () => UploadedFile::fake()->image('plant.png')->size(5121)],
        ];
    }

    /** @return array<string, array{0: callable(): UploadedFile}> */
    public static function validPhotos(): array
    {
        return [
            'jpg' => [fn () => UploadedFile::fake()->image('plant.jpg', 24, 24)],
            'jpeg' => [fn () => UploadedFile::fake()->image('plant.jpeg', 24, 24)],
            'png' => [fn () => UploadedFile::fake()->image('plant.png', 24, 24)],
            'exactly 5MB png' => [fn () => UploadedFile::fake()->image('plant.png', 24, 24)->size(5120)],
        ];
    }

    /** @param callable(): UploadedFile $photo */
    #[DataProvider('validPhotos')]
    public function test_registration_accepts_jpg_and_png_up_to_5mb(callable $photo): void
    {
        Storage::fake('local');
        $owner = User::factory()->create();

        $this->actingAs($owner)->post(route('plants.store'), [
            'name' => '写真テスト',
            'daily_base_ml' => 100,
            'photo' => $photo(),
        ])->assertSessionHasNoErrors();

        $plant = $owner->plants()->sole();
        Storage::disk('local')->assertExists($plant->photo_path);
    }

    /** @param callable(): UploadedFile $photo */
    #[DataProvider('invalidPhotos')]
    public function test_registration_rejects_invalid_photos_and_saves_nothing(callable $photo): void
    {
        Storage::fake('local');
        $owner = User::factory()->create();

        $this->actingAs($owner)->post(route('plants.store'), [
            'name' => '写真テスト',
            'daily_base_ml' => 100,
            'photo' => $photo(),
        ])->assertRedirect(route('plants.create'))->assertSessionHasErrors('photo');

        $this->assertDatabaseMissing('plants', ['user_id' => $owner->id]);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    /** @param callable(): UploadedFile $photo */
    #[DataProvider('invalidPhotos')]
    public function test_update_rejects_invalid_photos_and_keeps_the_existing_one(callable $photo): void
    {
        Storage::fake('local')->put('plants/current.jpg', 'current photo');
        $owner = User::factory()->create();
        $plant = Plant::factory()->for($owner)->create([
            'name' => '元の名前',
            'photo_path' => 'plants/current.jpg',
        ]);

        $this->actingAs($owner)->patch(route('plants.update', $plant), [
            'name' => '変更後の名前',
            'daily_base_ml' => 100,
            'photo' => $photo(),
        ])->assertRedirect(route('plants.edit', $plant))->assertSessionHasErrors('photo');

        $this->assertDatabaseHas('plants', [
            'id' => $plant->id,
            'name' => '元の名前',
            'photo_path' => 'plants/current.jpg',
        ]);
        Storage::disk('local')->assertExists('plants/current.jpg');
    }

    public function test_update_without_a_new_photo_keeps_the_existing_one(): void
    {
        Storage::fake('local')->put('plants/current.jpg', 'current photo');
        $owner = User::factory()->create();
        $plant = Plant::factory()->for($owner)->create(['photo_path' => 'plants/current.jpg']);

        $this->actingAs($owner)->patch(route('plants.update', $plant), [
            'name' => '名前だけ変更',
            'daily_base_ml' => 100,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('plants', ['id' => $plant->id, 'name' => '名前だけ変更', 'photo_path' => 'plants/current.jpg']);
        Storage::disk('local')->assertExists('plants/current.jpg');
    }

    public function test_replacing_a_photo_removes_the_old_file_and_stores_the_new_one(): void
    {
        Storage::fake('local')->put('plants/old.jpg', 'old photo');
        $owner = User::factory()->create();
        $plant = Plant::factory()->for($owner)->create(['photo_path' => 'plants/old.jpg']);

        $this->actingAs($owner)->patch(route('plants.update', $plant), [
            'name' => $plant->name,
            'daily_base_ml' => 100,
            'photo' => UploadedFile::fake()->image('new.png', 24, 24),
        ])->assertSessionHasNoErrors();

        $plant->refresh();
        $this->assertNotSame('plants/old.jpg', $plant->photo_path);
        Storage::disk('local')->assertExists($plant->photo_path);
        Storage::disk('local')->assertMissing('plants/old.jpg');
    }

    public function test_another_user_cannot_replace_or_view_the_photo(): void
    {
        Storage::fake('local')->put('plants/private.jpg', 'private photo');
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $plant = Plant::factory()->for($owner)->create(['photo_path' => 'plants/private.jpg']);

        $this->actingAs($other)->patch(route('plants.update', $plant), [
            'name' => '乗っ取り',
            'daily_base_ml' => 100,
            'photo' => UploadedFile::fake()->image('evil.png', 24, 24),
        ])->assertForbidden();
        $this->actingAs($other)->get(route('plants.photo', $plant))->assertForbidden();

        $this->assertDatabaseHas('plants', ['id' => $plant->id, 'photo_path' => 'plants/private.jpg']);
        Storage::disk('local')->assertExists('plants/private.jpg');
    }

    public function test_guest_cannot_view_a_plant_photo(): void
    {
        Storage::fake('local')->put('plants/private.jpg', 'private photo');
        $plant = Plant::factory()->create(['photo_path' => 'plants/private.jpg']);

        $this->get(route('plants.photo', $plant))->assertRedirect(route('login'));
    }

    public function test_photo_is_not_publicly_reachable_by_url(): void
    {
        Storage::fake('local');
        $owner = User::factory()->create();

        $this->actingAs($owner)->post(route('plants.store'), [
            'name' => '公開されないこと',
            'daily_base_ml' => 100,
            'photo' => UploadedFile::fake()->image('plant.png', 24, 24),
        ]);

        $plant = $owner->plants()->sole();
        Storage::disk('public')->assertMissing($plant->photo_path);
    }
}
