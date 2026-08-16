<?php

namespace App\Services;

use App\Contracts\Repository\AlbumRepositoryInterface;
use App\Contracts\Repository\PhotoRepositoryInterface;
use App\Contracts\Repository\UserRepositoryInterface;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Support\Str;

readonly class SeederService
{
    public function __construct(
        private UserRepositoryInterface $userRepository,
        private AlbumRepositoryInterface $albumRepository,
        private PhotoRepositoryInterface $photoRepository,
    ) {
    }

    public function seed(int $count): void
    {
        $userIds = $this->seedUsers($count);
        $albumIds = $this->seedAlbums($count, $userIds);
        $this->seedPhotos($count, $albumIds);
    }

    public function clear(): void
    {
        $this->userRepository->clearAll();
    }

    private function seedUsers(int $count): array
    {
        $passwordHash = User::getEncryptedPassword((string) config('params.default_password'));

        $rows = [];
        $names = [];
        for ($i = 0; $i < $count; $i++) {
            $name = 'name_'.Str::random();
            $names[] = $name;
            $rows[] = [
                'first_name' => $name,
                'last_name' => 'surname_'.Str::random(),
                'email' => strtolower($name).'@example.com',
                'password_hash' => $passwordHash,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        $this->userRepository->batchInsert($rows);

        return array_column($this->userRepository->findByFirstNames($names), 'id');
    }

    private function seedAlbums(int $count, array $userIds): array
    {
        $rows = [];
        $titles = [];
        for ($i = 0; $i < $count; $i++) {
            foreach ($userIds as $userId) {
                $title = 'album_'.Str::random();
                $titles[] = $title;
                $rows[] = [
                    'user_id' => $userId,
                    'title' => $title,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
        }

        $this->albumRepository->batchInsert($rows);

        return array_column($this->albumRepository->findByTitles($titles), 'id');
    }

    private function seedPhotos(int $count, array $albumIds): void
    {
        $rows = [];
        for ($i = 0; $i < $count; $i++) {
            foreach ($albumIds as $albumId) {
                $rows[] = [
                    'album_id' => $albumId,
                    'title' => 'photo_'.Str::random(),
                    'file_name' => random_int(1, 10).'.jpg',
                    'source' => Photo::SOURCE_SEED,
                    'created_at' => now(),
                ];
            }
        }

        $this->photoRepository->batchInsert($rows);
    }
}
