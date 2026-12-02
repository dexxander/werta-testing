<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** DEMO ONLY: an email shown in the demo inbox instead of being sent. */
class MockEmail extends Model
{
    protected $fillable = ['to_name', 'to_email', 'subject', 'body', 'kind', 'invite_token', 'read_at'];

    protected $casts = ['read_at' => 'datetime'];

    public static function send(string $toName, string $toEmail, string $subject, string $body, string $kind = 'notice', ?string $token = null): self
    {
        return self::create([
            'to_name' => $toName, 'to_email' => $toEmail, 'subject' => $subject,
            'body' => $body, 'kind' => $kind, 'invite_token' => $token,
        ]);
    }
}
