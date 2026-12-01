<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\Attachment;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Storage;

class AttachmentController extends Controller
{
    use AuthorizesRequests;

    public function download(Attachment $attachment)
    {
        $this->authorize('download', $attachment);

        $disk = Storage::disk('local');

        if (!$disk->exists($attachment->file_path)) {
            abort(404, 'فایل روی سرور موجود نیست.');
        }

        return response()->download(
            $disk->path($attachment->file_path),
            $attachment->file_name
        );
    }
}