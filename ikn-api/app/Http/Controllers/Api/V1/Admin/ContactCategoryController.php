<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Admin\ContactCategoryRequest;
use App\Http\Resources\ContactCategoryResource;
use App\Models\ContactCategory;
use App\Models\User;
use App\Services\Auth\ModuleAccess;
use App\Services\Contact\ContactAccess;
use App\Services\Contact\ContactCategoryService;
use Illuminate\Http\Request;

/**
 * Kategori pesan kontak (modul settings, ASUMSI A-114): nama, email penerima, akun yang boleh membuka, teks bantuan.
 * Hapus kategori yang masih punya pesan = 409 CONTACT_CATEGORY_IN_USE kecuali `moveTo` diisi; kategori bawaan = 409
 * CONTACT_CATEGORY_DEFAULT.
 */
class ContactCategoryController extends ApiController
{
    public function __construct(private ContactCategoryService $service)
    {
    }

    public function index()
    {
        return $this->data(ContactCategoryResource::collection(
            ContactCategory::with('admins')->withCount('messages')->ordered()->get()
        ));
    }

    public function store(ContactCategoryRequest $request)
    {
        $category = $this->service->create($request->validated());

        return $this->created($this->resource($category));
    }

    public function update(ContactCategoryRequest $request, ContactCategory $contactCategory)
    {
        $category = $this->service->update($contactCategory, $request->validated());

        return $this->data($this->resource($category));
    }

    public function destroy(Request $request, ContactCategory $contactCategory)
    {
        $data = $request->validate(['moveTo' => ['nullable', 'integer']]);
        $this->service->delete($contactCategory, isset($data['moveTo']) ? (int) $data['moveTo'] : null);

        return $this->deleted();
    }

    /** Pemilih akun: admin aktif bermodul messages (super admin selalu termasuk dan selalu bisa membuka). */
    public function adminOptions(ModuleAccess $access)
    {
        return $this->data($access->adminsWith(ContactAccess::MODULE)->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values()->map(fn (User $user) => [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'isSuperAdmin' => $user->isSuperAdmin(),
        ])->all());
    }

    private function resource(ContactCategory $category): ContactCategoryResource
    {
        return new ContactCategoryResource($category->fresh()->load('admins')->loadCount('messages'));
    }
}
