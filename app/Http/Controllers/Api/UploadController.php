<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\UploadRules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class UploadController extends Controller
{
    public function store(Request $request)
    {
        // Where the file is going decides what it may be. Older open forms
        // send no context; they get the rules for attachments on a change.
        $context = $request->input('context', 'changes');
        if (! array_key_exists($context, UploadRules::CONTEXTS)) {
            abort(422, 'Unknown upload.');
        }

        if (! UploadRules::allowsUploads($context)) {
            return response()->json([
                'success' => false,
                'message' => 'Files can\'t be attached here.',
            ], 422);
        }

        $rules = UploadRules::for($context);

        $request->validate([
            'file' => [
                'required',
                'file',
                'max:'.($rules['max_mb'] * 1024),
                'mimetypes:'.implode(',', UploadRules::mimes($context)),
            ],
        ], [
            'file.max' => "That file is larger than {$rules['max_mb']}MB.",
            'file.mimetypes' => 'That type of file is not accepted here. '.UploadRules::summary($context).' are.',
        ]);

        $file = $request->file('file');
        $uuid = Str::uuid();
        $extension = $file->guessExtension() ?: 'bin';
        $filename = "{$uuid}.{$extension}";

        $path = $file->storeAs('uploads/temp', $filename, 'local');

        // Track uploads in session so only this user can reference/delete them
        $sessionUploads = $request->session()->get('pending_uploads', []);
        $sessionUploads[] = $filename;
        $request->session()->put('pending_uploads', $sessionUploads);

        // Remember where it was uploaded for, so the submission can check it
        // against the rules for where it ends up.
        // (The map is stored whole: a file name's dot would read as nesting.)
        $contexts = $request->session()->get('upload_contexts', []);
        $contexts[$filename] = $context;
        $request->session()->put('upload_contexts', $contexts);

        return response()->json([
            'success' => true,
            'filename' => $filename,
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getMimeType(),
            'file_size' => $file->getSize(),
        ]);
    }

    public function destroy(Request $request, string $filename)
    {
        // Validate filename format (UUID.ext)
        if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\.\w+$/', $filename)) {
            abort(400, 'Invalid filename.');
        }

        // Only allow deletion of files uploaded in this session
        $sessionUploads = $request->session()->get('pending_uploads', []);
        if (!in_array($filename, $sessionUploads)) {
            abort(403, 'Not your upload.');
        }

        $path = "uploads/temp/{$filename}";
        if (Storage::disk('local')->exists($path)) {
            Storage::disk('local')->delete($path);
        }

        $request->session()->put('pending_uploads', array_values(array_diff($sessionUploads, [$filename])));

        return response()->json(['success' => true]);
    }
}
