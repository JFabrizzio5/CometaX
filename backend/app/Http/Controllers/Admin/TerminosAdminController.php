<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\TermsVersion;
use App\Services\Correos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class TerminosAdminController extends Controller
{
    public function index(): View
    {
        return view('admin.terms.index', [
            'versions' => TermsVersion::withCount('acceptances')->latest('id')->get(),
            'totalClientes' => Client::count(),
            'actual' => TermsVersion::current(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'version' => ['required', 'string', 'max:20', 'unique:terms_versions,version'],
            'title' => ['required', 'string', 'max:150'],
            'summary' => ['nullable', 'string', 'max:3000'],
            'effective_at' => ['required', 'date'],
            'file' => ['required', 'file', 'mimes:pdf', 'max:20480'],
        ]);
        $bin = $request->file('file')->get();
        $path = "terminos/terminos-v{$data['version']}.pdf";
        Storage::disk('local')->put($path, $bin);

        TermsVersion::create([...collect($data)->except('file')->all(), 'file_path' => $path, 'sha256' => hash('sha256', $bin)]);

        return back()->with('status', "Versión {$data['version']} guardada como borrador. Revísala y publícala.");
    }

    public function publish(Request $request, TermsVersion $version, Correos $correos): RedirectResponse
    {
        abort_if($version->published_at, 403, 'Ya está publicada.');
        $version->update(['published_at' => now(), 'published_by' => auth('consultant')->id()]);

        $avisados = 0;
        if ($request->boolean('avisar')) {
            foreach (Client::with('users')->get() as $client) {
                $avisados += (int) $correos->terminosNuevos($version, $client);
            }
        }

        return back()->with('status', "Términos v{$version->version} publicados".($avisados ? " y avisados por correo a {$avisados} cliente(s)." : '.').' Los contratos nuevos ya los usan.');
    }

    public function pdf(TermsVersion $version): Response
    {
        return Storage::disk('local')->response($version->file_path, "CometaX-Terminos-v{$version->version}.pdf");
    }
}
