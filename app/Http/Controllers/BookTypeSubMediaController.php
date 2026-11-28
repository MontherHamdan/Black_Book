<?php

namespace App\Http\Controllers;

use App\Models\BookTypeSubMedia;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class BookTypeSubMediaController extends Controller
{
    public function store(Request $request)
    {
        $isArrayUpload = is_array($request->file('media'));
        $fileRules = ['file', 'mimes:jpeg,png,jpg,gif,webp,mp4', 'max:10240'];

        $validated = $request->validate([
            'book_type_id' => 'required|exists:book_types,id',
            'media' => $isArrayUpload ? ['required', 'array', 'min:1'] : array_merge(['required'], $fileRules),
            'media.*' => $fileRules,
            'type' => 'required|in:image,video',
        ]);

        $files = $request->file('media');
        $files = is_array($files) ? $files : [$files];

        $storedPaths = [];

        try {
            DB::transaction(function () use ($files, $validated, &$storedPaths) {
                foreach ($files as $mediaFile) {
                    $extension = $mediaFile->getClientOriginalExtension();
                    $fileName = Str::uuid() . ($extension ? '.' . $extension : '');
                    $mediaPath = $mediaFile->storeAs('book_types/sub_media', $fileName, 'public');
                    $storedPaths[] = $mediaPath;

                    BookTypeSubMedia::create([
                        'book_type_id' => $validated['book_type_id'],
                        'media' => url('storage/' . $mediaPath),
                        'type' => $validated['type'],
                    ]);
                }
            });
        } catch (\Throwable $e) {
            foreach ($storedPaths as $path) {
                Storage::disk('public')->delete($path);
            }

            throw $e;
        }

        Cache::forget('book_types');

        $count = count($files);

        return back()->with(
            'success',
            $count > 1 ? "تم رفع {$count} ملفات بنجاح." : 'تم رفع الوسيط بنجاح.'
        );
    }

    public function destroy(BookTypeSubMedia $subMedia)
    {
        $filePath = str_replace(url('storage') . '/', '', $subMedia->media);
        if (file_exists(public_path('storage/' . $filePath))) {
            unlink(public_path('storage/' . $filePath));
        }

        $subMedia->delete();
        Cache::forget('book_types');

        return back()->with('success', 'Sub Media deleted successfully.');
    }
}
