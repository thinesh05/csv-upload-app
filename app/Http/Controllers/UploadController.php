<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use App\Http\Requests\CsvUploadRequest;
use App\Jobs\CsvUpload;
use App\Models\Upload;

class UploadController extends Controller
{
    public function index()
    {
        return view('uploads.index');
    }

    public function store(CsvUploadRequest $request)
    {
        $file = $request->file('file');
        $originalFilename = $file->getClientOriginalName();
        
        $fileHash = hash_file('sha256', $file->getRealPath());
        
        $existingUpload = Upload::where('file_hash', $fileHash)->first();
        
        if ($existingUpload) {
            $existingUpload->update([
                'status' => 'pending',
                'error_message' => null,
            ]);
            
            CsvUpload::dispatch($existingUpload);
            
            return response()->json([
                'message' => 'File already exists. Re-processing...',
                'upload' => $existingUpload,
            ]);
        }
        
        $filename = time() . '_' . $originalFilename;
        $filePath = $file->storeAs('uploads', $filename);
        
        $upload = Upload::create([
            'filename' => $filename,
            'original_filename' => $originalFilename,
            'file_path' => $filePath,
            'file_hash' => $fileHash,
            'status' => 'pending',
        ]);
        
        CsvUpload::dispatch($upload);
        
        return response()->json([
            'message' => 'File uploaded successfully. Processing started.',
            'upload' => $upload,
        ], 201);
    }

    public function list()
    {
        $uploads = Upload::orderBy('created_at', 'desc')
            ->limit(50)
            ->get();
            
        return response()->json($uploads);
    }

    public function show(Upload $upload)
    {
        return response()->json($upload);
    }
}
