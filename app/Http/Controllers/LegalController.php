<?php

namespace App\Http\Controllers;

use App\LegalDocuments;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class LegalController extends Controller
{
    public function show(string $document): View
    {
        abort_unless(LegalDocuments::available(), 404);
        $markdown = File::get((string) LegalDocuments::file($document));

        return view('legal', [
            'title' => $document === 'terms' ? 'Terms of Service' : 'Privacy Policy',
            'body' => Str::markdown($markdown, ['html_input' => 'strip', 'allow_unsafe_links' => false]),
        ]);
    }
}
