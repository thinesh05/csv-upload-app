<?php

namespace App\Jobs;

use App\Models\Upload;
use App\Models\Product;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;

class CsvUpload implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * The upload instance.
     *
     * @var \App\Models\Upload
     */

    public $upload;

    /**
     * Create a new job instance.
     *
     * @param  \App\Models\Upload  $upload
     * @return void
     */
    public function __construct(Upload $upload)
    {
        $this->upload = $upload;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        try {
            $this->upload->update(['status' => 'processing']);

            $content = Storage::get($this->upload->file_path);
            $content = mb_convert_encoding($content, 'UTF-8', 'UTF-8');
            
            $lines = str_getcsv($content, "\n");
            $header = null;
            $rows = [];
            
            foreach ($lines as $line) {
                $row = str_getcsv($line);
                
                if (!$header) {
                    $header = array_map(function($h) {
                        return trim($h);
                    }, $row);
                    continue;
                }
                
                if (count($row) === count($header)) {
                    $rows[] = array_combine($header, $row);
                }
            }

            $totalRows = count($rows);
            $this->upload->update(['total_rows' => $totalRows, 'processed_rows' => 0]);

            $chunks = array_chunk($rows, 100);
            $processedCount = 0;

            foreach ($chunks as $chunk) {
                DB::transaction(function () use ($chunk, &$processedCount) {
                    foreach ($chunk as $row) {
                        $data = [
                            'unique_key' => trim($row['UNIQUE_KEY'] ?? ''),
                            'product_title' => trim($row['PRODUCT_TITLE'] ?? ''),
                            'product_description' => trim($row['PRODUCT_DESCRIPTION'] ?? ''),
                            'style' => trim($row['STYLE'] ?? ''),
                            'sanmar_mainframe_color' => trim($row['SANMAR_MAINFRAME_COLOR'] ?? ''),
                            'size' => trim($row['SIZE'] ?? ''),
                            'color_name' => trim($row['COLOR_NAME'] ?? ''),
                            'piece_price' => !empty($row['PIECE_PRICE']) ? (float) $row['PIECE_PRICE'] : null,
                        ];

                        if (empty($data['unique_key'])) {
                            continue;
                        }

                        Product::updateOrCreate(
                            ['unique_key' => $data['unique_key']],
                            $data
                        );

                        $processedCount++;
                    }
                });

                $this->upload->update(['processed_rows' => $processedCount]);
            }

            $this->upload->update([
                'status' => 'completed',
                'processed_rows' => $processedCount,
            ]);

        } catch (\Exception $e) {
            $this->upload->update([
                'status' => 'failed',
                'error_message' => $e->getMessage(),
            ]);
            
            throw $e;
        }
    }

    /**
     * Handle a job failure.
     *
     * @param  \Throwable  $exception
     * @return void
     */
    public function failed(\Throwable $exception)
    {
        $this->upload->update([
            'status' => 'failed',
            'error_message' => $exception->getMessage(),
        ]);
    }
}