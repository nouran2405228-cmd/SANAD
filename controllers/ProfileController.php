<?php

declare(strict_types=1);

namespace Sanad\Controllers;

use Sanad\Models\DashboardException;
use Sanad\Models\ProfileRepository;
use Sanad\Models\UserRepository;
use Throwable;

final class ProfileController
{
    private const ROLES = ['PATIENT', 'DOCTOR', 'NURSE', 'ADMIN'];
    private const MAX_PHOTO_BYTES = 2 * 1024 * 1024;
    private const MAX_PHOTO_WIDTH = 4096;
    private const MAX_PHOTO_HEIGHT = 4096;
    private const MAX_PHOTO_PIXELS = 12000000;

    public function __construct(
        private readonly ProfileRepository $profiles,
        private readonly UserRepository $users,
        private readonly SessionManager $session,
        private readonly CsrfGuard $csrf
    ) {
    }

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $post
     * @param array<string, mixed> $files
     * @return array<string, mixed>
     */
    //public function handle//
    public function handle(string $method, array $query, array $post, array $files): array
    {
        $this->session->start();
        $userId = filter_var(
            $_SESSION['user_id'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        $role = $_SESSION['role'] ?? null;

        if ($userId === false || !is_string($role) || !in_array($role, self::ROLES, true)) {
            throw new DashboardException('Please sign in.', 401);
        }

        $profile = $this->profiles->find($userId, $role);
        if ($profile === null) {
            throw new DashboardException('Please sign in again to continue.', 401);
        }

        if ($method === 'GET') {
            if (($query['action'] ?? '') !== 'profile') {
                throw new DashboardException('Unknown action.', 404);
            }

            return [
                'profile' => $profile + ['can_upload_photo' => $role === 'DOCTOR'],
                'csrf_token' => $this->csrf->token(),
            ];
        }

        if ($method !== 'POST') {
            throw new DashboardException('Method not allowed.', 405);
        }

        $token = is_string($post['csrf_token'] ?? null) ? $post['csrf_token'] : null;
        if (!$this->csrf->isValid($token)) {
            throw new DashboardException('Invalid security token. Reload the page and try again.', 419);
        }
        if (($post['action'] ?? '') !== 'save') {
            throw new DashboardException('Unknown action.', 404);
        }

        $photo = $files['photo'] ?? null;
        $hasPhoto = is_array($photo)
            && (int) ($photo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        if ($hasPhoto && $role !== 'DOCTOR') {
            throw new DashboardException('Photo upload is available to doctors only.', 403);
        }

        $fullName = is_string($post['full_name'] ?? null) ? trim($post['full_name']) : '';
        if (mb_strlen($fullName) < 2 || mb_strlen($fullName) > 120
            || preg_match("/^[\\p{L}\\p{M}][\\p{L}\\p{M} .'-]*$/u", $fullName) !== 1
        ) {
            throw new DashboardException('Please enter a valid full name (2-120 characters).', 422);
        }

        $phoneNumber = is_string($post['phone_number'] ?? null) ? trim($post['phone_number']) : '';
        if (!$this->users->isValidPhoneNumber($phoneNumber)) {
            throw new DashboardException('Please enter a valid mobile number.', 422);
        }
        if ($this->users->phoneExists($phoneNumber, $userId)) {
            throw new DashboardException('This mobile number is already in use.', 422);
        }

        $newPhoto = null;
        if ($hasPhoto) {
            if (!is_array($photo)) {
                throw new DashboardException('The photo could not be processed. Please choose another image.', 422);
            }
            $newPhoto = $this->storeDoctorPhoto($photo);
        }

        try {
            $this->profiles->save(
                $userId,
                $fullName,
                $phoneNumber,
                $newPhoto['url'] ?? null
            );
        } catch (Throwable $exception) {
            if ($newPhoto !== null && is_file($newPhoto['path'])) {
                unlink($newPhoto['path']);
            }
            throw $exception;
        }

        if (array_key_exists('full_name', $_SESSION)) {
            $_SESSION['full_name'] = $fullName;
        }

        if ($newPhoto !== null) {
            $this->removePreviousCustomPhoto($profile['image_url']);
        }

        $refreshedProfile = $this->profiles->find($userId, $role);
        if ($refreshedProfile === null) {
            throw new DashboardException('Profile could not be loaded after saving.', 500);
        }

        return [
            'message' => 'Profile saved successfully.',
            'profile' => $refreshedProfile + ['can_upload_photo' => $role === 'DOCTOR'],
        ];
    }

    /**
     * @param array<string, mixed> $upload
     * @return array{url:string,path:string}
     */
    private function storeDoctorPhoto(array $upload): array
    {
        $error = (int) ($upload['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            throw new DashboardException('The photo must be no larger than 2 MB.', 422);
        }
        if ($error !== UPLOAD_ERR_OK || !is_string($upload['tmp_name'] ?? null) || !is_uploaded_file($upload['tmp_name'])) {
            throw new DashboardException('The photo could not be processed. Please choose another image.', 422);
        }

        $temporaryPath = $upload['tmp_name'];
        $fileSize = filesize($temporaryPath);
        if ($fileSize === false || $fileSize < 1 || $fileSize > self::MAX_PHOTO_BYTES) {
            throw new DashboardException('The photo must be no larger than 2 MB.', 422);
        }

        $originalName = $upload['name'] ?? null;
        if (!is_string($originalName)) {
            throw new DashboardException('The photo could not be processed. Please choose another image.', 422);
        }
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        if (!in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            throw new DashboardException('The photo must be JPEG, PNG, or WebP.', 422);
        }

        if (!class_exists(\finfo::class)) {
            throw new DashboardException('Photo upload is currently unavailable.', 503);
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($temporaryPath);
        $image = @getimagesize($temporaryPath);
        $allowedTypes = [
            IMAGETYPE_JPEG => ['image/jpeg', ['jpg', 'jpeg']],
            IMAGETYPE_PNG => ['image/png', ['png']],
            IMAGETYPE_WEBP => ['image/webp', ['webp']],
        ];
        $imageType = is_array($image) ? ($image[2] ?? null) : null;

        if (!is_int($imageType) || !isset($allowedTypes[$imageType])
            || $mime !== $allowedTypes[$imageType][0]
            || !in_array($extension, $allowedTypes[$imageType][1], true)
        ) {
            throw new DashboardException('The photo must be JPEG, PNG, or WebP.', 422);
        }

        $width = (int) ($image[0] ?? 0);
        $height = (int) ($image[1] ?? 0);
        if ($width < 1 || $height < 1 || $width > self::MAX_PHOTO_WIDTH
            || $height > self::MAX_PHOTO_HEIGHT || $width * $height > self::MAX_PHOTO_PIXELS
        ) {
            throw new DashboardException('The photo dimensions are too large.', 422);
        }

        if (!function_exists('imagecreatefromstring') || !function_exists('imagejpeg')) {
            throw new DashboardException('Photo upload is currently unavailable.', 503);
        }

        $bytes = file_get_contents($temporaryPath);
        if ($bytes === false) {
            throw new DashboardException('The photo could not be processed. Please choose another image.', 422);
        }

        set_error_handler(static function (int $severity, string $message): never {
            throw new \ErrorException($message, 0, $severity);
        });
        try {
            $decoded = imagecreatefromstring($bytes);
        } catch (Throwable) {
            $decoded = false;
        } finally {
            restore_error_handler();
        }
        if ($decoded === false) {
            throw new DashboardException('The photo could not be processed. Please choose another image.', 422);
        }

        $uploadDirectory = dirname(__DIR__) . '/views/assets/uploads/doctors';
        $viewsDirectory = realpath(dirname(__DIR__) . '/views');
        if ($viewsDirectory === false) {
            imagedestroy($decoded);
            throw new DashboardException('Photo storage is unavailable.', 500);
        }
        if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0755, true) && !is_dir($uploadDirectory)) {
            imagedestroy($decoded);
            throw new DashboardException('Photo storage is unavailable.', 500);
        }

        $resolvedDirectory = realpath($uploadDirectory);
        $expectedPrefix = rtrim($viewsDirectory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if ($resolvedDirectory === false
            || stripos($resolvedDirectory . DIRECTORY_SEPARATOR, $expectedPrefix) !== 0
        ) {
            imagedestroy($decoded);
            throw new DashboardException('Photo storage is unavailable.', 500);
        }

        $filename = bin2hex(random_bytes(16)) . '.jpg';
        $destination = $resolvedDirectory . DIRECTORY_SEPARATOR . $filename;
        $reencoded = imagecreatetruecolor($width, $height);
        if ($reencoded === false) {
            imagedestroy($decoded);
            throw new DashboardException('The photo could not be processed. Please choose another image.', 422);
        }
        $background = imagecolorallocate($reencoded, 255, 255, 255);
        if ($background === false || !imagefill($reencoded, 0, 0, $background)
            || !imagecopy($reencoded, $decoded, 0, 0, 0, 0, $width, $height)
        ) {
            imagedestroy($decoded);
            imagedestroy($reencoded);
            throw new DashboardException('The photo could not be processed. Please choose another image.', 422);
        }
        imagedestroy($decoded);

        $stored = imagejpeg($reencoded, $destination, 88);
        imagedestroy($reencoded);
        if (!$stored) {
            if (is_file($destination)) {
                unlink($destination);
            }
            throw new DashboardException('Photo storage is unavailable.', 500);
        }

        return [
            'url' => 'assets/uploads/doctors/' . $filename,
            'path' => $destination,
        ];
    }

    private function removePreviousCustomPhoto(?string $imageUrl): void
    {
        if ($imageUrl === null || !str_starts_with($imageUrl, 'assets/uploads/doctors/')) {
            return;
        }

        $filename = substr($imageUrl, strlen('assets/uploads/doctors/'));
        if (preg_match('/^[a-f0-9]{32}\.jpg$/', $filename) !== 1) {
            return;
        }

        $path = dirname(__DIR__) . '/views/assets/uploads/doctors/' . $filename;
        if (is_file($path) && !unlink($path)) {
            error_log('[SANAD profile] Could not remove replaced doctor photo.');
        }
    }
}
