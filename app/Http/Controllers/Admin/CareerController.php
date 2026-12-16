<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Career;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class CareerController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Admin/Careers', [
            'careers' => Career::query()
                ->withCount(['modules', 'users'])
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:180', 'unique:careers,name'],
            'short_name' => ['nullable', 'string', 'max:60'],
        ]);

        Career::create([
            ...$data,
            'sort_order' => (int) Career::query()->max('sort_order') + 1,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Carrera creada.']);

        return back();
    }

    public function update(Request $request, Career $career): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:180', Rule::unique('careers', 'name')->ignore($career->id)],
            'short_name' => ['nullable', 'string', 'max:60'],
        ]);

        $career->update($data);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Carrera actualizada.']);

        return back();
    }

    public function destroy(Career $career): RedirectResponse
    {
        $career->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Carrera eliminada.']);

        return back();
    }
}
