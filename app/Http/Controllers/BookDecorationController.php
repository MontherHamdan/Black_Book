<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateDisplayOrderRequest;
use App\Models\BookDecoration;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class BookDecorationController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $bookDecorations = BookDecoration::inDisplayOrder()->get();
        $reordering = $request->boolean('reorder');

        return view('admin.book_decorations.index', compact('bookDecorations', 'reordering'));
    }

    public function updateOrder(UpdateDisplayOrderRequest $request): RedirectResponse
    {
        BookDecoration::reorderForDisplay($request->validated('order'));

        return to_route('book-decorations.index')->with('success', 'تم حفظ ترتيب ظهور الزخارف.');
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        return view('admin.book_decorations.create');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name'  => 'nullable|string|max:255',
            'image' => 'required|image|mimes:jpg,png,jpeg,gif,webp|max:2048',
        ]);

        $imageFile = $request->file('image');
        $timestamp = time();
        $originalName = $imageFile->getClientOriginalName();
        $imageName = $timestamp . '_' . $originalName;
        $imagePath = $imageFile->storeAs('book_decorations', $imageName, 'public');
        $imageUrl = url('storage/' . $imagePath);

        BookDecoration::create([
            'name'  => $validated['name'] ?? pathinfo($originalName, PATHINFO_FILENAME), // لو ما كتب اسم، ناخذ اسم الملف بدون الامتداد
            'image' => $imageUrl,
        ]);

        return redirect()->route('book-decorations.index')
            ->with('success', 'Book Decoration created successfully.');
    }



    /**
     * Show the form for editing the specified resource.
     */
    public function edit(BookDecoration $bookDecoration)
    {
        [$displayPosition, $decorationCount] = $bookDecoration->displayPosition();

        return view('admin.book_decorations.edit', compact('bookDecoration', 'displayPosition', 'decorationCount'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, BookDecoration $bookDecoration)
    {
        $validated = $request->validate([
            'name'  => 'nullable|string|max:255',
            'image' => 'nullable|image|mimes:jpg,png,jpeg,gif,webp|max:2048',
            'display_position' => ['sometimes', 'required', 'integer', 'min:1'],
        ], [
            'display_position.required' => 'أدخل ترتيب العرض.',
            'display_position.integer' => 'ترتيب العرض لازم يكون رقمًا صحيحًا.',
            'display_position.min' => 'ترتيب العرض يبدأ من 1.',
        ]);
        $position = isset($validated['display_position']) ? (int) $validated['display_position'] : null;
        unset($validated['display_position'], $validated['image']);

        $imagePath = null;
        if ($imageFile = $request->file('image')) {
            $imagePath = $imageFile->store('book_decorations', 'public');
            if ($imagePath === false) {
                throw ValidationException::withMessages(['image' => 'تعذّر حفظ الصورة. حاول مرة ثانية.']);
            }
            $validated['image'] = url('storage/' . $imagePath);

            if (empty($validated['name'])) {
                $validated['name'] = pathinfo($imageFile->getClientOriginalName(), PATHINFO_FILENAME);
            }
        }

        try {
            $oldImage = $bookDecoration->updateAtDisplayPosition($position, function (BookDecoration $decoration) use ($validated) {
                $oldImage = $decoration->image;
                $decoration->update($validated);

                return $oldImage;
            });
        } catch (Throwable $error) {
            if ($imagePath !== null) {
                Storage::disk('public')->delete($imagePath);
            }
            throw $error;
        }

        $storageUrl = url('storage') . '/';
        if ($imagePath !== null && $oldImage && str_starts_with($oldImage, $storageUrl)) {
            Storage::disk('public')->delete(substr($oldImage, strlen($storageUrl)));
        }

        return redirect()->route('book-decorations.index')
            ->with('success', 'Book Decoration updated successfully.');
    }


    /**
     * Remove the specified resource from storage.
     */
    public function destroy(BookDecoration $bookDecoration)
    {
        if ($bookDecoration->image) {
            $oldImagePath = str_replace(url('storage') . '/', '', $bookDecoration->image);
            if (file_exists(public_path('storage/' . $oldImagePath))) {
                unlink(public_path('storage/' . $oldImagePath));
            }
        }

        $bookDecoration->delete();

        return redirect()->route('book-decorations.index')->with('success', 'Book Decoration deleted successfully.');
    }
}
