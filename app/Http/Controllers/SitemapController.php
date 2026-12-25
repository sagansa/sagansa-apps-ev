<?php

namespace App\Http\Controllers;

class SitemapController extends Controller
{
    public function index()
    {
        $baseUrl = rtrim(config('app.url') ?: url('/'), '/');
        $urls = [
            ['loc' => $baseUrl . '/'],
            ['loc' => $baseUrl . '/en'],
        ];

        return response()
            ->view('sitemap.index', ['urls' => $urls])
            ->header('Content-Type', 'application/xml');
    }
}
