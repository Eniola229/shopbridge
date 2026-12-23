<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\App\PasswordRequest;
use App\Http\Requests\App\ProfileRequest;
use App\Mail\ConfirmNewEmailMail;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\R2Storage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

class ProfileController extends Controller
{
    public function show(Request $request)
    {
        return view('app.profile', [
            'user' => $request->user(),
            'timezones' => \DateTimeZone::listIdentifiers(),
            'currencies' => ProfileRequest::CURRENCIES,
            'countries' => require resource_path('content/countries.php'),
        ]);
    }

    public function update(ProfileRequest $request)
    {
        $user = $request->user();
        $data = $request->safe()->except(['email', 'current_password']);
        $user->update($data + ['marketing_opt_in' => $request->boolean('marketing_opt_in')]);

        // The email changes only after the NEW address is confirmed, so a typo cannot lock anyone out.
        $email = strtolower($request->validated('email'));
        if ($email === $user->email) {
            return back()->with('status', 'Your profile is saved.');
        }

        $user->forceFill(['pending_email' => $email])->save();
        $link = URL::temporarySignedRoute('app.profile.email.confirm', now()->addDay(), ['hash' => sha1($email)]);
        Mail::to($email)->queue(new ConfirmNewEmailMail($user->name, $link));

        return back()->with('status', 'Your profile is saved. We sent a link to '.$email.'. Your email changes when you open it.');
    }

    public function confirmEmail(Request $request, string $hash)
    {
        $user = $request->user();
        $email = $user->pending_email;

        if (! $email || ! hash_equals(sha1($email), $hash) || User::withTrashed()->where('email', $email)->whereKeyNot($user->id)->exists()) {
            return redirect()->route('app.profile')->with('error', 'That link can no longer be used. Change your email again to get a new one.');
        }

        $before = ['email' => $user->email];
        $user->forceFill(['email' => $email, 'pending_email' => null, 'email_verified_at' => now()])->save();
        AuditLogger::log('user.email_changed', $user, $before, ['email' => $email]);

        return redirect()->route('app.profile')->with('status', 'Your email is changed.');
    }

    public function password(PasswordRequest $request)
    {
        $user = $request->user();
        $user->update(['password' => $request->validated('password')]);
        AuditLogger::log('user.password_changed', $user);

        return back()->with('status', 'Your password is changed.');
    }

    public function removeAvatar(Request $request, R2Storage $r2)
    {
        $user = $request->user();
        if ($user->avatar_key && $r2->configured()) {
            $r2->delete($user->avatar_key);
        }
        $user->forceFill(['avatar_key' => null])->save();

        return back()->with('status', 'Picture removed.');
    }
}
