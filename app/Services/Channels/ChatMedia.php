<?php

namespace App\Services\Channels;

use App\Models\Message;
use App\Models\Upload;
use App\Services\PlanLimits;
use App\Services\R2Storage;
use Illuminate\Support\Str;

/** Chat attachments live in the private bucket and are only reachable through short-lived links. */
class ChatMedia
{
    public const TYPES = [
        'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'video/mp4' => 'mp4', 'application/pdf' => 'pdf',
        'audio/ogg' => 'ogg', 'audio/mpeg' => 'mp3', 'audio/mp4' => 'm4a', 'video/3gpp' => '3gp', 'audio/aac' => 'aac', 'audio/amr' => 'amr', 'audio/x-m4a' => 'm4a',
    ];

    public function __construct(private R2Storage $r2, private PlanLimits $limits)
    {
    }

    public static function ready(): bool
    {
        return app(R2Storage::class)->configured() && (bool) config('r2.private_bucket');
    }

    public static function kind(string $mime): string
    {
        return str_starts_with($mime, 'image/') ? 'image' : (str_starts_with($mime, 'video/') ? 'video' : (str_starts_with($mime, 'audio/') ? 'audio' : 'file'));
    }

    public function url(Message $m, int $minutes = 30): ?string
    {
        if (! $m->media_key) {
            return null;
        }

        return $m->media_private ? $this->r2->private()->presignGet($m->media_key, $minutes) : rtrim((string) config('r2.public_url'), '/').'/'.$m->media_key;
    }

    public function bytes(Message $m): string
    {
        return ($m->media_private ? $this->r2->private() : $this->r2)->get($m->media_key);
    }

    /** Copies a file a customer sent into storage, counted against the plan like any other upload. */
    public function store(Message $m, string $bytes, ?string $name): void
    {
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if (! isset(self::TYPES[$mime])) {
            throw new ChannelException('This type of file is not accepted.');
        }
        $this->limits->ensureStorage($m->business_id, strlen($bytes));
        $key = 'businesses/'.$m->business_id.'/chat/'.Str::uuid7().'.'.self::TYPES[$mime];
        $this->r2->private()->put($key, $bytes, $mime);
        $upload = new Upload();
        $upload->forceFill(['business_id' => $m->business_id, 'r2_key' => $key, 'mime' => $mime, 'size' => strlen($bytes), 'purpose' => 'chat', 'verified_at' => now(), 'name' => $name ? Str::limit($name, 180, '') : null]);
        $upload->save();
        $m->update(['media_key' => $key, 'media_private' => true, 'media_mime' => $mime, 'media_name' => $name ? Str::limit($name, 180, '') : null, 'type' => self::kind($mime)]);
    }
}
