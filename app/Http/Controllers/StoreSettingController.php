<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateStoreSettingRequest;
use App\Models\StoreSetting;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

class StoreSettingController extends Controller
{
    public function index(): View
    {
        return view('settings.index', [
            'setting' => StoreSetting::current(),
        ]);
    }

    public function update(UpdateStoreSettingRequest $request): RedirectResponse
    {
        $setting = StoreSetting::current();
        $data = $request->validated();

        $newLogoPath = null;
        $newQrisPath = null;

        try {
            $newLogoPath = $this->storeUploadedFile(
                $request->file('logo'),
                'store/logo',
                'Gagal menyimpan logo toko.'
            );

            $newQrisPath = $this->storeUploadedFile(
                $request->file('qris_image'),
                'store/qris',
                'Gagal menyimpan gambar QRIS.'
            );

            $removeLogo = $request->boolean('remove_logo');
            $removeQris = $request->boolean('remove_qris_image');

            [$updated, $oldLogo, $oldQris] = DB::transaction(function () use (
                $setting,
                $request,
                $data,
                $newLogoPath,
                $newQrisPath,
                $removeLogo,
                $removeQris
            ): array {
                $locked = StoreSetting::query()->whereKey($setting->id)->lockForUpdate()->firstOrFail();

                $oldLogo = $locked->logo;
                $oldQris = $locked->qris_image;

                $nextLogo = $newLogoPath !== null
                    ? $newLogoPath
                    : ($removeLogo ? null : $oldLogo);

                $nextQris = $newQrisPath !== null
                    ? $newQrisPath
                    : ($removeQris ? null : $oldQris);

                $address = isset($data['address']) && $data['address'] !== '' ? (string) $data['address'] : null;
                $phone = isset($data['phone']) && $data['phone'] !== '' ? (string) $data['phone'] : null;

                $locked->update([
                    'store_name' => (string) $data['store_name'],
                    'address' => $address,
                    'phone' => $phone,
                    'logo' => $nextLogo,
                    'qris_image' => $nextQris,
                    'receipt_title' => (string) $data['receipt_title'],
                    'receipt_footer' => (string) ($data['receipt_footer'] ?? ''),
                    'show_logo_on_receipt' => $request->has('show_logo_on_receipt')
                        ? $request->boolean('show_logo_on_receipt')
                        : (bool) $locked->show_logo_on_receipt,
                    'auto_print_receipt' => $request->has('auto_print_receipt')
                        ? $request->boolean('auto_print_receipt')
                        : (bool) $locked->auto_print_receipt,
                    'receipt_paper_size' => (string) $data['receipt_paper_size'],
                ]);

                ActivityLogger::log(
                    $request->user(),
                    'store_setting_updated',
                    "Memperbarui pengaturan toko {$locked->store_name} (kertas {$locked->receipt_paper_size})."
                );

                return [$locked->fresh() ?? $locked, $oldLogo, $oldQris];
            });
        } catch (Throwable $exception) {
            if ($newLogoPath !== null) {
                Storage::disk('public')->delete($newLogoPath);
            }
            if ($newQrisPath !== null) {
                Storage::disk('public')->delete($newQrisPath);
            }

            throw $exception;
        }

        if ($oldLogo && $oldLogo !== $updated->logo) {
            Storage::disk('public')->delete($oldLogo);
        }

        if ($oldQris && $oldQris !== $updated->qris_image) {
            Storage::disk('public')->delete($oldQris);
        }

        return redirect()
            ->route('settings.index')
            ->with('success', 'Pengaturan toko dan tampilan struk berhasil disimpan.');
    }

    private function storeUploadedFile(?UploadedFile $file, string $directory, string $errorMessage): ?string
    {
        if ($file === null) {
            return null;
        }

        $putResult = Storage::disk('public')->putFile($directory, $file);
        if ($putResult === false) {
            throw new RuntimeException($errorMessage);
        }

        return $putResult;
    }
}
