<?php

namespace App\Services\Media;

use App\Models\User;
use App\Models\UserAvatar;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class AvatarService
{
    /**
     * Process, resize, optimize and save image without deleting existing avatars.
     */
    public function storeProcessedImage(User $user, UploadedFile $file): string
    {
        $disk = config('filesystems.default');
        $realPath = $file->getRealPath();
        $imageInfo = @getimagesize($realPath);
        if (! $imageInfo) {
            throw new \InvalidArgumentException('Не удалось определить формат изображения аватара.');
        }

        [$origWidth, $origHeight] = $imageInfo;
        if ($origWidth > 6000 || $origHeight > 6000) {
            throw new \InvalidArgumentException('Разрешение изображения слишком велико (максимум 6000x6000 px).');
        }

        $img = @imagecreatefromstring(file_get_contents($realPath));
        if (! $img) {
            throw new \InvalidArgumentException('Не удалось обработать изображение аватара.');
        }

        if (function_exists('exif_read_data')) {
            $exif = @exif_read_data($realPath);
            if (! empty($exif['Orientation'])) {
                switch ($exif['Orientation']) {
                    case 3:
                        $img = imagerotate($img, 180, 0);
                        break;
                    case 6:
                        $img = imagerotate($img, -90, 0);
                        break;
                    case 8:
                        $img = imagerotate($img, 90, 0);
                        break;
                }
            }
        }

        $width = imagesx($img);
        $height = imagesy($img);
        $targetSize = 600;
        $newImg = imagecreatetruecolor($targetSize, $targetSize);
        $white = imagecolorallocate($newImg, 255, 255, 255);
        imagefill($newImg, 0, 0, $white);

        if ($width > $height) {
            $srcX = (int) (($width - $height) / 2);
            $srcY = 0;
            $srcW = $height;
            $srcH = $height;
        } else {
            $srcX = 0;
            $srcY = (int) (($height - $width) / 2);
            $srcW = $width;
            $srcH = $width;
        }

        imagecopyresampled($newImg, $img, 0, 0, $srcX, $srcY, $targetSize, $targetSize, $srcW, $srcH);

        $path = "avatars/{$user->id}_".Str::uuid().'.jpg';

        ob_start();
        imagejpeg($newImg, null, 80);
        $imageData = ob_get_clean();

        Storage::disk($disk)->put($path, $imageData);

        imagedestroy($img);
        imagedestroy($newImg);

        return $path;
    }

    /**
     * Legacy direct update (stores in history as approved & active).
     */
    public function updateAvatar(User $user, UploadedFile $file): string
    {
        $path = $this->storeProcessedImage($user, $file);

        DB::transaction(function () use ($user, $path) {
            UserAvatar::where('user_id', $user->id)->update(['is_active' => false]);
            UserAvatar::create([
                'user_id' => $user->id,
                'path' => $path,
                'is_active' => true,
                'moderation_status' => 'approved',
                'sort_order' => (int) UserAvatar::where('user_id', $user->id)->max('sort_order') + 1,
            ]);
            $user->update(['avatar_path' => $path]);
        });

        return $path;
    }

    public function createPendingAvatar(User $user, UploadedFile $file): UserAvatar
    {
        $currentCount = UserAvatar::where('user_id', $user->id)
            ->whereIn('moderation_status', ['approved', 'pending'])
            ->count();

        if ($currentCount >= UserAvatar::MAX_PER_USER) {
            throw new \DomainException('Можно хранить не более '.UserAvatar::MAX_PER_USER.' аватарок. Удалите старую перед загрузкой новой.');
        }

        $path = $this->storeProcessedImage($user, $file);

        return UserAvatar::create([
            'user_id' => $user->id,
            'path' => $path,
            'is_active' => false,
            'moderation_status' => 'pending',
            'sort_order' => (int) UserAvatar::where('user_id', $user->id)->max('sort_order') + 1,
        ]);
    }

    public function activateAvatar(User $user, UserAvatar $avatar): void
    {
        if ($avatar->user_id !== $user->id || $avatar->moderation_status !== 'approved') {
            throw new \DomainException('Активировать можно только одобренную собственную аватарку.');
        }

        DB::transaction(function () use ($user, $avatar) {
            UserAvatar::where('user_id', $user->id)->update(['is_active' => false]);
            $avatar->update(['is_active' => true]);
            User::whereKey($user->id)->update(['avatar_path' => $avatar->path]);
            $user->avatar_path = $avatar->path;
        });
    }

    public function deleteAvatarItem(User $user, UserAvatar $avatar): void
    {
        if ($avatar->user_id !== $user->id) {
            throw new \DomainException('Нельзя удалить чужую аватарку.');
        }

        $disk = config('filesystems.default');
        $wasActive = $avatar->is_active || $user->avatar_path === $avatar->path;
        $path = $avatar->path;

        DB::transaction(function () use ($user, $avatar, $wasActive, $disk, $path) {
            $avatar->delete();
            Storage::disk($disk)->delete($path);

            if ($wasActive) {
                $next = UserAvatar::where('user_id', $user->id)
                    ->where('moderation_status', 'approved')
                    ->latest('id')
                    ->first();

                if ($next) {
                    $next->update(['is_active' => true]);
                    User::whereKey($user->id)->update(['avatar_path' => $next->path]);
                    $user->avatar_path = $next->path;
                } else {
                    User::whereKey($user->id)->update(['avatar_path' => null]);
                    $user->avatar_path = null;
                }
            }
        });
    }

    /**
     * Delete currently active avatar.
     */
    public function deleteAvatar(User $user): void
    {
        $active = UserAvatar::where('user_id', $user->id)
            ->where(function ($q) use ($user) {
                $q->where('is_active', true);
                if ($user->avatar_path) {
                    $q->orWhere('path', $user->avatar_path);
                }
            })
            ->first();

        if ($active) {
            $this->deleteAvatarItem($user, $active);

            return;
        }

        if ($user->avatar_path) {
            Storage::disk(config('filesystems.default'))->delete($user->avatar_path);
            $user->update(['avatar_path' => null]);
        }
    }
}
