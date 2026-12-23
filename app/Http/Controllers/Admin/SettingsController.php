<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EmailMessage;
use App\Models\Setting;
use App\Services\AuditLogger;
use App\Services\R2Storage;
use App\Support\Brand;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

class SettingsController extends Controller
{
    public function index()
    {
        $this->authorize('settings.view');

        return view('admin.settings.index', ['socials' => Brand::socials(), 'emails' => EmailMessage::latest()->take(15)->get()]);
    }

    public function update(Request $request)
    {
        $this->authorize('settings.edit');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'support_email' => ['required', 'email'],
            'footer_text' => ['nullable', 'string', 'max:300'],
            'socials' => ['array'],
            'socials.*' => ['nullable', 'url:https', 'max:200'],
        ]);
        $before = ['name' => Brand::name(), 'socials' => Brand::socials()];
        Setting::set('brand.name', $data['name']);
        Setting::set('brand.support_email', $data['support_email']);
        Setting::set('brand.footer_text', $data['footer_text'] ?? null);
        Setting::set('brand.socials', array_intersect_key($data['socials'] ?? [], config('shopbridge.socials')));
        AuditLogger::log('settings.updated', null, $before, ['name' => $data['name'], 'socials' => Brand::socials()]);

        return back()->with('status', 'Settings saved.');
    }

    public function testR2(R2Storage $r2)
    {
        $this->authorize('settings.edit');
        $error = $r2->test();

        return $error ? back()->with('error', $error) : back()->with('status', 'R2 works: a test file was written, read and deleted.');
    }

    public function testMail(Request $request)
    {
        $this->authorize('settings.edit');
        try {
            Mail::raw('This is a test email from '.Brand::name().'.', fn ($m) => $m->to($request->user('admin')->email)->subject('Test email'));
        } catch (\Throwable $e) {
            return back()->with('error', 'The email was not sent: '.$e->getMessage());
        }

        return back()->with('status', 'Brevo accepted the test email. Check your inbox.');
    }
}
