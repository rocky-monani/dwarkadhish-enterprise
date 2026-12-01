<?php

namespace App\Http\Controllers;

use App\Models\Retailer;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RetailerController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));
        $showDeleted = $request->boolean('deleted') && auth()->user()?->isAdmin();

        $query = $showDeleted
            ? Retailer::onlyTrashed()->orderByDesc('deleted_at')
            : Retailer::orderBy('name');

        if ($search !== '') {
            $query->where('name', 'like', '%' . $search . '%');
        }

        $retailers = $query->paginate(40)->withQueryString();

        return view('retailers.index', compact('retailers', 'search', 'showDeleted'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:200',
        ]);

        [$retailer, $wasCreated] = Retailer::ensureExists($validated['name']);

        return redirect()->route('retailers.index')->with(
            'success',
            $wasCreated ? "New retailer added: \"{$retailer->name}\"" : "Retailer \"{$retailer->name}\" already exists."
        );
    }

    public function update(Request $request, $id)
    {
        $retailer = Retailer::findOrFail($id);
        $clean = mb_strtoupper(trim(preg_replace('/\s+/', ' ', (string) $request->input('name', ''))), 'UTF-8');
        $request->merge(['name' => $clean]);

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:200',
                Rule::unique('retailers', 'name')->ignore($retailer->id),
            ],
        ]);

        $retailer->update(['name' => $validated['name']]);

        return redirect()->route('retailers.index')->with('success', "Retailer updated to \"{$retailer->name}\".");
    }

    public function destroy($id)
    {
        $retailer = Retailer::findOrFail($id);
        $name = $retailer->name;
        $retailer->delete();

        return redirect()->route('retailers.index')->with('success', "Retailer \"{$name}\" soft-deleted.");
    }

    public function restore($id)
    {
        $retailer = Retailer::onlyTrashed()->findOrFail($id);
        $retailer->restore();

        return redirect()->route('retailers.index', ['deleted' => 1])->with('success', "Retailer \"{$retailer->name}\" restored.");
    }
}
