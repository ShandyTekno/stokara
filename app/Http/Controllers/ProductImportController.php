<?php

namespace App\Http\Controllers;

use App\Exports\ProductTemplateExport;
use App\Imports\ProductsImport;
use App\Services\ProductService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ProductImportController extends Controller
{
    public function template(): BinaryFileResponse
    {
        return Excel::download(new ProductTemplateExport, 'template-import-barang-stokara.xlsx');
    }

    public function import(Request $request, ProductService $productService): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:5120'],
        ], [
            'file.required' => 'Pilih file Excel atau CSV terlebih dahulu.',
            'file.mimes' => 'File harus berformat .xlsx, .xls, atau .csv.',
            'file.max' => 'Ukuran file maksimal 5 MB.',
        ]);

        $importer = new ProductsImport($request->user(), $productService);
        Excel::import($importer, $request->file('file'));

        if ($importer->imported === 0 && $importer->skipped === 0) {
            return back()->withErrors([
                'file' => 'Tidak ada baris barang yang terbaca. Pastikan kolom "nama_barang" terisi sesuai template.',
            ]);
        }

        $message = "{$importer->imported} barang berhasil diimpor.";
        if ($importer->skipped > 0) {
            $message .= " {$importer->skipped} baris dilewati karena kode duplikat.";
        }

        return back()->with('success', $message);
    }
}
