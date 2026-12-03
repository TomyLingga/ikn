<?php

namespace Tests\Feature\Requests;

use App\Mail\Requests\ContactMessageAdmin;
use App\Models\ContactCategory;
use App\Models\ContactMessage;
use App\Models\User;
use App\Models\UserNotification;
use Database\Seeders\ContactCategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Kategori pesan kontak (ASUMSI A-114): CRUD modul settings, daftar publik, kategori wajib di formulir, hak buka per
 * akun (daftar, detail 404, hitungan, badge, lonceng), email ke penerima kategori, pindah kategori.
 */
class ContactCategoryTest extends TestCase
{
    use RefreshDatabase;

    /** Ganti pengguna di tengah test: guard sanctum menyimpan pengguna sebelumnya, jadi dilupakan dulu. */
    public function actingAs($user, $guard = null)
    {
        $this->app['auth']->forgetGuards();

        return parent::actingAs($user, $guard);
    }

    private function category(string $slug): ContactCategory
    {
        return ContactCategory::where('slug', $slug)->firstOrFail();
    }

    private function message(string $slug, array $attributes = []): ContactMessage
    {
        return ContactMessage::create($attributes + [
            'type' => 'contact', 'category_id' => $this->category($slug)->id, 'name' => 'Pengirim '.$slug, 'email' => $slug.'@contoh.com', 'message' => 'Halo',
        ]);
    }

    private function send(array $overrides = [])
    {
        return $this->postJson('/api/v1/contact', $overrides + ['name' => 'Maria', 'email' => 'maria@contoh.com', 'subject' => 'Tanya', 'message' => 'Halo']);
    }

    // ---------------------------------------------------------------- bawaan + publik

    public function test_default_categories_are_seeded_and_public_list_hides_recipients(): void
    {
        $this->assertSame(
            ['penawaran-harga', 'informasi-produk', 'kemitraan', 'rekrutmen', 'vendor-pengadaan', 'media-humas', 'keluhan-pelanggan', 'lainnya'],
            ContactCategory::ordered()->pluck('slug')->all()
        );
        $this->assertSame('lainnya', ContactCategory::fallback()->slug);
        $this->assertSame(1, ContactCategory::where('is_default', true)->count());

        // Seeder dan migrasi idempoten: jalan ulang tidak menambah dan tidak menimpa suntingan admin.
        $this->category('kemitraan')->update(['name' => ['id' => 'Kerja sama', 'en' => 'Cooperation']]);
        ContactCategorySeeder::ensureDefaults();
        $this->seed(ContactCategorySeeder::class);
        $this->assertSame(8, ContactCategory::count());
        $this->assertSame('Kerja sama', $this->category('kemitraan')->name['id']);

        $this->category('penawaran-harga')->update(['emails' => ['marketing@ptikn.com']]);
        $this->category('penawaran-harga')->admins()->sync([$this->adminWith(['messages'])->id]);
        $this->category('rekrutmen')->update(['is_active' => false]);

        $list = $this->getJson('/api/v1/content/contact-categories')->assertOk();
        $this->assertSame(7, count($list->json('data')));
        $this->assertNotContains('rekrutmen', array_column($list->json('data'), 'slug'));
        $quote = $list->json('data.0');
        $this->assertSame('penawaran-harga', $quote['slug']);
        $this->assertSame('Price quotes and purchasing', $quote['name']['en']);
        $this->assertSame('/permintaan/penawaran', $quote['helpUrl']);
        $this->assertNotSame('', $quote['helpText']['id']);
        $this->assertNull($list->json('data.1.helpText'));
        $this->assertSame(['id', 'slug', 'name', 'helpText', 'helpUrl', 'helpLinkLabel', 'isDefault'], array_keys($quote));
        $this->assertStringNotContainsString('marketing@ptikn.com', $list->getContent());
    }

    // ---------------------------------------------------------------- CRUD admin

    public function test_admin_crud_validation_and_default_protection(): void
    {
        $admin = $this->adminWith(['settings']);
        $inbox = $this->adminWith(['messages'], ['name' => 'Inbox Satu']);
        $customer = $this->customer();

        $this->actingAs($this->adminWith(['messages']))->getJson('/api/v1/admin/contact-categories')->assertForbidden();

        $list = $this->actingAs($admin)->getJson('/api/v1/admin/contact-categories')->assertOk();
        $this->assertSame(8, count($list->json('data')));
        $this->assertSame([], $list->json('data.0.emails'));
        $this->assertSame(0, $list->json('data.0.messageCount'));

        // Email dirapikan (trim, huruf kecil, ganda digabung); slug dari nama ID.
        $created = $this->actingAs($admin)->postJson('/api/v1/admin/contact-categories', [
            'name' => ['id' => 'Layanan Purna Jual', 'en' => 'After-sales service'],
            'emails' => [' Service@PTIKN.com ', 'service@ptikn.com', 'kabag.service@ptikn.com'],
            'adminIds' => [$inbox->id],
            'helpText' => ['id' => 'Sertakan nomor pesanan.', 'en' => 'Include the order number.'],
            'helpUrl' => 'https://ptikn.com/layanan',
            'helpLinkLabel' => ['id' => 'Panduan layanan'],
            'sortOrder' => 3,
        ])->assertCreated()
            ->assertJsonPath('data.slug', 'layanan-purna-jual')
            ->assertJsonPath('data.emails', ['service@ptikn.com', 'kabag.service@ptikn.com'])
            ->assertJsonPath('data.admins.0.id', $inbox->id)
            ->assertJsonPath('data.admins.0.eligible', true)
            ->assertJsonPath('data.helpLinkLabel.en', 'Panduan layanan')
            ->assertJsonPath('data.isActive', true)
            ->assertJsonPath('data.isDefault', false)
            ->assertJsonPath('data.sortOrder', 3);
        $id = $created->json('data.id');

        // Validasi: nama wajib, email tidak valid, lebih dari 10 alamat, akun bukan admin, tautan bukan path/http.
        $this->actingAs($admin)->postJson('/api/v1/admin/contact-categories', ['name' => ['id' => '']])->assertStatus(422)->assertJsonValidationErrors(['name.id']);
        $this->actingAs($admin)->putJson("/api/v1/admin/contact-categories/{$id}", ['name' => ['id' => 'X'], 'emails' => ['bukan-email']])
            ->assertStatus(422)->assertJsonValidationErrors(['emails.0']);
        $eleven = array_map(fn ($i) => "tim{$i}@ptikn.com", range(1, 11));
        $this->actingAs($admin)->putJson("/api/v1/admin/contact-categories/{$id}", ['name' => ['id' => 'X'], 'emails' => $eleven])
            ->assertStatus(422)->assertJsonValidationErrors(['emails']);
        $this->actingAs($admin)->putJson("/api/v1/admin/contact-categories/{$id}", ['name' => ['id' => 'X'], 'adminIds' => [$customer->id]])
            ->assertStatus(422)->assertJsonValidationErrors(['adminIds.0']);
        foreach (['javascript:alert(1)', '//evil.example', 'kontak'] as $bad) {
            $this->actingAs($admin)->putJson("/api/v1/admin/contact-categories/{$id}", ['name' => ['id' => 'X'], 'helpUrl' => $bad])
                ->assertStatus(422)->assertJsonValidationErrors(['helpUrl']);
        }
        // Sepuluh alamat + ganda tetap diterima (ganda tidak dihitung).
        $this->actingAs($admin)->putJson("/api/v1/admin/contact-categories/{$id}", [
            'name' => ['id' => 'Purna Jual'], 'emails' => array_merge(array_slice($eleven, 0, 10), ['TIM1@ptikn.com']),
            'adminIds' => [], 'helpUrl' => '/kontak', 'isActive' => false,
        ])->assertOk()
            ->assertJsonPath('data.slug', 'layanan-purna-jual') // slug tidak berubah
            ->assertJsonPath('data.name.id', 'Purna Jual')
            ->assertJsonPath('data.admins', [])
            ->assertJsonPath('data.helpUrl', '/kontak')
            ->assertJsonPath('data.isActive', false);
        $this->assertCount(10, ContactCategory::find($id)->emails);

        // Kategori bawaan: tidak bisa dinonaktifkan atau dihapus, tetapi bisa disunting.
        $default = ContactCategory::fallback();
        $this->actingAs($admin)->putJson("/api/v1/admin/contact-categories/{$default->id}", ['name' => ['id' => 'Lainnya'], 'isActive' => false])
            ->assertStatus(422)->assertJsonValidationErrors(['isActive']);
        $this->actingAs($admin)->putJson("/api/v1/admin/contact-categories/{$default->id}", ['name' => ['id' => 'Lain-lain'], 'emails' => ['umum@ptikn.com']])
            ->assertOk()->assertJsonPath('data.isDefault', true)->assertJsonPath('data.isActive', true);
        $this->actingAs($admin)->deleteJson("/api/v1/admin/contact-categories/{$default->id}")
            ->assertStatus(409)->assertJsonPath('code', 'CONTACT_CATEGORY_DEFAULT');

        // Hapus: kategori berpesan = 409 kecuali pesannya dipindahkan.
        ContactMessage::create(['type' => 'contact', 'category_id' => $id, 'name' => 'A', 'email' => 'a@x.com', 'message' => 'm']);
        $counts = collect($this->actingAs($admin)->getJson('/api/v1/admin/contact-categories')->json('data'))->pluck('messageCount', 'id');
        $this->assertSame(1, $counts[$id]);
        $this->actingAs($admin)->deleteJson("/api/v1/admin/contact-categories/{$id}")
            ->assertStatus(409)->assertJsonPath('code', 'CONTACT_CATEGORY_IN_USE')->assertJsonPath('meta.messageCount', 1);
        $this->actingAs($admin)->deleteJson("/api/v1/admin/contact-categories/{$id}?moveTo={$id}")->assertStatus(422)->assertJsonValidationErrors(['moveTo']);
        $this->actingAs($admin)->deleteJson("/api/v1/admin/contact-categories/{$id}?moveTo={$default->id}")->assertOk();
        $this->assertDatabaseMissing('contact_categories', ['id' => $id]);
        $this->assertSame($default->id, ContactMessage::firstOrFail()->category_id);

        $empty = $this->category('media-humas');
        $this->actingAs($admin)->deleteJson("/api/v1/admin/contact-categories/{$empty->id}")->assertOk();
        $this->assertDatabaseMissing('contact_categories', ['slug' => 'media-humas']);
    }

    public function test_admin_options_list_active_admins_with_messages_module(): void
    {
        $settings = $this->adminWith(['settings']);
        $inbox = $this->adminWith(['messages'], ['name' => 'Bagian Pesan']);
        $super = $this->superAdmin(['name' => 'Super']);
        $this->adminWith(['orders']);
        User::factory()->admin(['messages'])->inactive()->create();

        $options = $this->actingAs($settings)->getJson('/api/v1/admin/contact-categories/admin-options')->assertOk()->json('data');
        $this->assertEqualsCanonicalizing([$inbox->id, $super->id], array_column($options, 'id'));
        $this->assertSame(['id', 'name', 'email', 'isSuperAdmin'], array_keys($options[0]));
        $this->actingAs($inbox)->getJson('/api/v1/admin/contact-categories/admin-options')->assertForbidden();
    }

    // ---------------------------------------------------------------- formulir publik

    public function test_contact_form_requires_an_active_category(): void
    {
        Mail::fake();
        $this->adminWith(['messages']);

        $this->send()->assertStatus(422)->assertJsonValidationErrors(['categoryId']);
        $this->send(['categoryId' => 999999])->assertStatus(422)->assertJsonValidationErrors(['categoryId']);
        $this->category('rekrutmen')->update(['is_active' => false]);
        $this->send(['categoryId' => $this->category('rekrutmen')->id])->assertStatus(422)->assertJsonValidationErrors(['categoryId']);
        $this->assertSame(0, ContactMessage::count());

        $partner = $this->category('kemitraan');
        $this->send(['categoryId' => $partner->id])->assertCreated()->assertJsonPath('data.category.slug', 'kemitraan');
        $this->assertSame('contact', ContactMessage::where('category_id', $partner->id)->firstOrFail()->type);

        // Kategori penawaran harga menandai pesan sebagai quote (kolom type lama).
        $this->send(['categoryId' => $this->category('penawaran-harga')->id, 'productSlug' => 'resiprene-35'])->assertCreated();
        $quote = ContactMessage::orderByDesc('id')->firstOrFail();
        $this->assertSame('quote', $quote->type);
        $this->assertSame('resiprene-35', $quote->meta['productSlug']);
    }

    // ---------------------------------------------------------------- penerima email + lonceng

    public function test_new_message_mails_category_addresses_or_admins_who_may_open_it(): void
    {
        Mail::fake();
        $open = $this->adminWith(['messages'], ['email' => 'pesan@ptikn.com']);
        $picked = $this->adminWith(['messages'], ['email' => 'hr@ptikn.com']);
        $super = $this->superAdmin(['email' => 'super@ptikn.com']);
        $this->adminWith(['orders'], ['email' => 'penjualan@ptikn.com']);

        // 1. Email kategori terisi: hanya alamat itu, satu email per alamat; akun admin tidak dikirimi.
        $quote = $this->category('penawaran-harga');
        $quote->update(['emails' => ['marketing@ptikn.com', 'manajer.marketing@ptikn.com']]);
        $this->send(['categoryId' => $quote->id])->assertCreated();
        Mail::assertQueued(ContactMessageAdmin::class, 2);
        Mail::assertQueued(ContactMessageAdmin::class, fn ($mail) => $mail->hasTo('marketing@ptikn.com') && $mail->admin === null && count($mail->to) === 1);
        Mail::assertQueued(ContactMessageAdmin::class, fn ($mail) => $mail->hasTo('manajer.marketing@ptikn.com'));
        Mail::assertNotQueued(ContactMessageAdmin::class, fn ($mail) => $mail->hasTo('pesan@ptikn.com') || $mail->hasTo('super@ptikn.com'));
        // Lonceng tetap ke akun yang boleh membuka kategori (semua admin modul messages + super admin).
        foreach ([$open, $picked, $super] as $admin) {
            $this->assertSame(1, UserNotification::where('user_id', $admin->id)->where('type', 'admin.contact_message_new')->count());
        }

        // 2. Email kosong + akun terpilih: hanya akun itu dan super admin (email dan lonceng).
        Mail::fake();
        $jobs = $this->category('rekrutmen');
        $jobs->admins()->sync([$picked->id]);
        $this->send(['categoryId' => $jobs->id])->assertCreated();
        Mail::assertQueued(ContactMessageAdmin::class, 2);
        Mail::assertQueued(ContactMessageAdmin::class, fn ($mail) => $mail->hasTo('hr@ptikn.com') && $mail->admin?->id === $picked->id);
        Mail::assertQueued(ContactMessageAdmin::class, fn ($mail) => $mail->hasTo('super@ptikn.com'));
        Mail::assertNotQueued(ContactMessageAdmin::class, fn ($mail) => $mail->hasTo('pesan@ptikn.com') || $mail->hasTo('penjualan@ptikn.com'));
        $this->assertSame(1, UserNotification::where('user_id', $open->id)->where('type', 'admin.contact_message_new')->count());
        $this->assertSame(2, UserNotification::where('user_id', $picked->id)->where('type', 'admin.contact_message_new')->count());

        // 3. Email kosong tanpa akun terpilih: semua admin aktif bermodul messages (perilaku lama).
        Mail::fake();
        $this->send(['categoryId' => $this->category('lainnya')->id])->assertCreated();
        Mail::assertQueued(ContactMessageAdmin::class, 3);
        Mail::assertQueued(ContactMessageAdmin::class, fn ($mail) => $mail->hasTo('pesan@ptikn.com'));
        Mail::assertNotQueued(ContactMessageAdmin::class, fn ($mail) => $mail->hasTo('penjualan@ptikn.com'));

        // Email ke alamat polos: sapaan netral, memuat kategori dan isi pesan, balasan ke pengirim.
        $this->app->instance('mailer', (new \Illuminate\Mail\MailManager($this->app))->mailer());
        $mail = new ContactMessageAdmin(ContactMessage::where('category_id', $quote->id)->with('category')->firstOrFail());
        $this->assertSame([], $mail->contact->getRelations()); // payload antrean tanpa relasi
        $html = $mail->render();
        $this->assertStringContainsString('Halo,', $html);
        $this->assertStringContainsString('Penawaran harga dan pembelian', $html);
        $this->assertStringContainsString('/admin/contact-messages?open=', $html);
        $this->assertTrue($mail->hasReplyTo('maria@contoh.com'));
    }

    // ---------------------------------------------------------------- hak buka per akun

    public function test_access_is_limited_to_categories_the_account_may_open(): void
    {
        $allowed = $this->adminWith(['messages']);
        $other = $this->adminWith(['messages']);
        $super = $this->superAdmin();
        $noModule = $this->adminWith(['orders']);

        $this->category('keluhan-pelanggan')->admins()->sync([$allowed->id]);
        $complaint = $this->message('keluhan-pelanggan');
        $general = $this->message('lainnya');
        $this->message('lainnya', ['status' => 'done']);

        // Akun terpilih dan super admin melihat semuanya.
        foreach ([$allowed, $super] as $user) {
            $list = $this->actingAs($user)->getJson('/api/v1/admin/contact-messages')->assertOk();
            $this->assertSame(3, $list->json('meta.total'));
            $this->assertSame(['new' => 2, 'in_progress' => 0, 'done' => 1], $list->json('meta.counts'));
            $this->assertSame(2, $this->actingAs($user)->getJson('/api/v1/admin/badges')->json('data.contactMessages'));
            $this->actingAs($user)->getJson('/api/v1/admin/contact-messages/'.$complaint->id)->assertOk()
                ->assertJsonPath('data.category.slug', 'keluhan-pelanggan')
                ->assertJsonPath('data.category.name.en', 'Customer complaints');
        }

        // Akun lain bermodul messages: kategori terbatas tidak ada di daftar, hitungan, badge; detail dan aksi = 404.
        $list = $this->actingAs($other)->getJson('/api/v1/admin/contact-messages')->assertOk();
        $this->assertSame(2, $list->json('meta.total'));
        $this->assertSame(['new' => 1, 'in_progress' => 0, 'done' => 1], $list->json('meta.counts'));
        $this->assertNotContains($complaint->id, array_column($list->json('data'), 'id'));
        $this->assertSame(1, $this->actingAs($other)->getJson('/api/v1/admin/badges')->json('data.contactMessages'));
        $this->actingAs($other)->getJson('/api/v1/admin/contact-messages/'.$complaint->id)->assertNotFound();
        $this->actingAs($other)->putJson('/api/v1/admin/contact-messages/'.$complaint->id.'/read')->assertNotFound();
        $this->actingAs($other)->putJson('/api/v1/admin/contact-messages/'.$complaint->id.'/status', ['status' => 'done'])->assertNotFound();
        $this->assertSame('new', $complaint->fresh()->status);
        $this->assertNull($complaint->fresh()->read_at);
        $this->actingAs($other)->getJson('/api/v1/admin/contact-messages/'.$general->id)->assertOk();
        // Filter ke kategori terbatas tidak membocorkan isinya.
        $filtered = $this->actingAs($other)->getJson('/api/v1/admin/contact-messages?categoryId='.$complaint->category_id)->assertOk();
        $this->assertSame(0, $filtered->json('meta.total'));
        $this->assertSame(['new' => 0, 'in_progress' => 0, 'done' => 0], $filtered->json('meta.counts'));

        // Filter kategori untuk akun yang boleh: daftar dan angka tab mengikuti kategori itu.
        $filtered = $this->actingAs($allowed)->getJson('/api/v1/admin/contact-messages?categoryId='.$complaint->category_id)->assertOk();
        $this->assertSame(1, $filtered->json('meta.total'));
        $this->assertSame(['new' => 1, 'in_progress' => 0, 'done' => 0], $filtered->json('meta.counts'));

        // Daftar kategori untuk filter/pindah: semua kategori, penanda canOpen per akun.
        $categories = collect($this->actingAs($other)->getJson('/api/v1/admin/contact-messages/categories')->assertOk()->json('data'))->keyBy('slug');
        $this->assertCount(8, $categories);
        $this->assertFalse($categories['keluhan-pelanggan']['canOpen']);
        $this->assertTrue($categories['lainnya']['canOpen']);
        $this->assertTrue($categories['lainnya']['isDefault']);
        $mine = collect($this->actingAs($allowed)->getJson('/api/v1/admin/contact-messages/categories')->json('data'))->keyBy('slug');
        $this->assertTrue($mine['keluhan-pelanggan']['canOpen']);

        // Tanpa modul messages tetap 403; akun terpilih yang kehilangan modul juga tidak bisa membuka.
        $this->actingAs($noModule)->getJson('/api/v1/admin/contact-messages')->assertForbidden();
        $this->assertNull($this->actingAs($noModule)->getJson('/api/v1/admin/badges')->json('data.contactMessages'));
        $allowed->update(['permissions' => ['orders']]);
        $this->actingAs($allowed->fresh())->getJson('/api/v1/admin/contact-messages/'.$complaint->id)->assertForbidden();

        // Akun terpilih dihapus: pembatasan tetap berlaku (kategori tidak terbuka sendiri untuk akun lain).
        $allowed->delete();
        $this->actingAs($other)->getJson('/api/v1/admin/contact-messages/'.$complaint->id)->assertNotFound();
        $this->actingAs($super)->getJson('/api/v1/admin/contact-messages/'.$complaint->id)->assertOk();
    }

    public function test_in_app_notifications_only_reach_admins_who_may_open_the_category(): void
    {
        Mail::fake();
        $allowed = $this->adminWith(['messages']);
        $other = $this->adminWith(['messages']);
        $super = $this->superAdmin();
        $complaints = $this->category('keluhan-pelanggan');
        $complaints->admins()->sync([$allowed->id]);

        $this->send(['categoryId' => $complaints->id])->assertCreated();

        $count = fn (User $user) => UserNotification::where('user_id', $user->id)->where('type', 'admin.contact_message_new')->count();
        $this->assertSame([1, 0, 1], [$count($allowed), $count($other), $count($super)]);
        $this->assertSame(1, $this->actingAs($allowed)->getJson('/api/v1/admin/badges')->json('data.notifications'));
        $this->assertSame(0, $this->actingAs($other)->getJson('/api/v1/admin/badges')->json('data.notifications'));
        $this->assertSame(0, $this->actingAs($other)->getJson('/api/v1/admin/notifications')->assertOk()->json('meta.total'));
    }

    // ---------------------------------------------------------------- pindah kategori

    public function test_admin_moves_a_message_to_another_category_and_its_team_is_notified(): void
    {
        Mail::fake();
        $triage = $this->adminWith(['messages'], ['email' => 'triase@ptikn.com']);
        $complaintsAdmin = $this->adminWith(['messages'], ['email' => 'keluhan@ptikn.com']);
        $complaints = $this->category('keluhan-pelanggan');
        $complaints->admins()->sync([$complaintsAdmin->id]);
        $vendors = $this->category('vendor-pengadaan');
        $vendors->update(['emails' => ['pengadaan@ptikn.com', 'kabag.pengadaan@ptikn.com']]);
        $message = $this->message('lainnya', ['read_at' => now()]);

        // Tanpa categoryId atau kategori yang sama: tidak pindah, tidak ada notifikasi.
        $this->actingAs($triage)->putJson('/api/v1/admin/contact-messages/'.$message->id.'/status', ['status' => 'in_progress', 'categoryId' => $message->category_id])
            ->assertOk()->assertJsonPath('data.moved', false)->assertJsonPath('data.category.slug', 'lainnya');
        Mail::assertNothingQueued();
        $this->actingAs($triage)->putJson('/api/v1/admin/contact-messages/'.$message->id.'/status', ['status' => 'new', 'categoryId' => 999999])
            ->assertStatus(422)->assertJsonValidationErrors(['categoryId']);
        $this->category('rekrutmen')->update(['is_active' => false]);
        $this->actingAs($triage)->putJson('/api/v1/admin/contact-messages/'.$message->id.'/status', ['status' => 'new', 'categoryId' => $this->category('rekrutmen')->id])
            ->assertStatus(422)->assertJsonValidationErrors(['categoryId']);

        // Pindah ke kategori ber-email: kedua alamat menerima, pesan kembali belum dibaca.
        $this->actingAs($triage)->putJson('/api/v1/admin/contact-messages/'.$message->id.'/status', ['status' => 'new', 'categoryId' => $vendors->id, 'note' => 'Ini penawaran vendor'])
            ->assertOk()
            ->assertJsonPath('data.moved', true)
            ->assertJsonPath('data.canOpen', true)
            ->assertJsonPath('data.category.slug', 'vendor-pengadaan')
            ->assertJsonPath('data.readAt', null)
            ->assertJsonPath('data.statusNote', 'Ini penawaran vendor');
        Mail::assertQueued(ContactMessageAdmin::class, 2);
        Mail::assertQueued(ContactMessageAdmin::class, fn ($mail) => $mail->hasTo('pengadaan@ptikn.com') && $mail->moved === true);
        Mail::assertQueued(ContactMessageAdmin::class, fn ($mail) => $mail->hasTo('kabag.pengadaan@ptikn.com'));
        // Lonceng: akun lain yang boleh membuka kategori tujuan, bukan pelaku.
        $moved = fn (User $user) => UserNotification::where('user_id', $user->id)->where('type', 'admin.contact_message_moved')->count();
        $this->assertSame([0, 1], [$moved($triage), $moved($complaintsAdmin)]);
        $note = UserNotification::where('user_id', $complaintsAdmin->id)->where('type', 'admin.contact_message_moved')->firstOrFail();
        $this->assertStringContainsString('Vendor dan pengadaan', $note->body['id']);
        $this->assertStringContainsString('Vendors and procurement', $note->body['en']);

        // Pindah ke kategori yang tidak bisa dibuka pelaku (triase): berhasil, lalu pesan hilang dari pandangannya.
        Mail::fake();
        $this->actingAs($triage)->putJson('/api/v1/admin/contact-messages/'.$message->id.'/status', ['status' => 'new', 'categoryId' => $complaints->id])
            ->assertOk()->assertJsonPath('data.moved', true)->assertJsonPath('data.canOpen', false);
        Mail::assertQueued(ContactMessageAdmin::class, fn ($mail) => $mail->hasTo('keluhan@ptikn.com') && $mail->moved === true);
        Mail::assertNotQueued(ContactMessageAdmin::class, fn ($mail) => $mail->hasTo('triase@ptikn.com'));
        $this->actingAs($triage)->getJson('/api/v1/admin/contact-messages/'.$message->id)->assertNotFound();
        $this->actingAs($complaintsAdmin)->getJson('/api/v1/admin/contact-messages/'.$message->id)->assertOk();
        $this->assertSame(2, $moved($complaintsAdmin));

        $this->app->instance('mailer', (new \Illuminate\Mail\MailManager($this->app))->mailer());
        $html = (new ContactMessageAdmin($message->fresh(), $complaintsAdmin, true))->render();
        $this->assertStringContainsString('dipindahkan ke kategori Keluhan pelanggan', $html);
        $this->assertStringContainsString('Halo '.$complaintsAdmin->name, $html);
    }

    // ---------------------------------------------------------------- migrasi data lama

    public function test_migration_maps_old_messages_to_categories(): void
    {
        require_once base_path('database/migrations/2026_12_02_000330_add_category_id_to_contact_messages_table.php');
        $migration = new \AddCategoryIdToContactMessagesTable();
        $migration->down();

        $row = fn (string $name, string $type) => ['type' => $type, 'name' => $name, 'email' => 'a@x.com', 'message' => 'm', 'status' => 'new', 'created_at' => now(), 'updated_at' => now()];
        DB::table('contact_messages')->insert([$row('Lama penawaran', 'quote'), $row('Lama umum', 'contact')]);

        $migration->up();

        $slug = fn (string $name) => DB::table('contact_messages')->join('contact_categories', 'contact_categories.id', '=', 'contact_messages.category_id')
            ->where('contact_messages.name', $name)->value('contact_categories.slug');
        $this->assertSame('penawaran-harga', $slug('Lama penawaran'));
        $this->assertSame('lainnya', $slug('Lama umum'));

        // Pesan yang dibuat tanpa kategori (kode lama, seeder) masuk kategori bawaan.
        $this->assertSame('lainnya', ContactMessage::create(['type' => 'contact', 'name' => 'B', 'email' => 'b@x.com', 'message' => 'm'])->category->slug);
    }

    // ---------------------------------------------------------------- review T5

    /** Pesan yang dipindahkan kembali `new` (tab Baru + badge tim tujuan) apa pun status yang dikirim modal. */
    public function test_moved_message_is_new_again_for_the_destination_team(): void
    {
        Mail::fake();
        $triage = $this->adminWith(['messages']);
        $vendorAdmin = $this->adminWith(['messages']);
        $vendors = $this->category('vendor-pengadaan');
        $vendors->admins()->sync([$vendorAdmin->id]);
        $message = $this->message('lainnya');

        $this->actingAs($triage)->putJson('/api/v1/admin/contact-messages/'.$message->id.'/status', ['status' => 'in_progress', 'categoryId' => $vendors->id])
            ->assertOk()->assertJsonPath('data.moved', true)->assertJsonPath('data.status', 'new')->assertJsonPath('data.readAt', null);
        $this->actingAs($vendorAdmin)->getJson('/api/v1/admin/contact-messages?status=new')->assertOk()->assertJsonPath('meta.counts.new', 1);
        $this->actingAs($vendorAdmin)->getJson('/api/v1/admin/badges')->assertOk()->assertJsonPath('data.contactMessages', 1);
    }

    /** Pesan di kategori terlarang menjawab 404 juga saat body tidak valid (bukan 422 yang membocorkan keberadaannya). */
    public function test_status_endpoint_hides_messages_of_closed_categories_before_validation(): void
    {
        $outsider = $this->adminWith(['messages']);
        $owner = $this->adminWith(['messages']);
        $complaints = $this->category('keluhan-pelanggan');
        $complaints->admins()->sync([$owner->id]);
        $message = $this->message('keluhan-pelanggan');

        $this->actingAs($outsider)->putJson('/api/v1/admin/contact-messages/'.$message->id.'/status', [])->assertNotFound();
        $this->actingAs($outsider)->putJson('/api/v1/admin/contact-messages/999999/status', [])->assertNotFound();
        $this->actingAs($owner)->putJson('/api/v1/admin/contact-messages/'.$message->id.'/status', [])->assertStatus(422);
    }

    /** Lonceng lama (memuat nama dan subjek) dihapus untuk akun yang tidak boleh membuka kategori tujuan. */
    public function test_moving_a_message_removes_bell_rows_of_admins_without_access(): void
    {
        Mail::fake();
        $triage = $this->adminWith(['messages']);
        $bystander = $this->adminWith(['messages']);
        $owner = $this->adminWith(['messages']);
        $complaints = $this->category('keluhan-pelanggan');
        $complaints->admins()->sync([$owner->id]);

        $this->send(['subject' => 'Subjek rahasia', 'categoryId' => $this->category('lainnya')->id])->assertCreated();
        $message = ContactMessage::latest('id')->firstOrFail();
        $rows = fn (User $user) => UserNotification::where('user_id', $user->id)->where('data->contactMessageId', (string) $message->id)->count();
        $this->assertSame([1, 1, 1], [$rows($triage), $rows($bystander), $rows($owner)]);

        $this->actingAs($triage)->putJson('/api/v1/admin/contact-messages/'.$message->id.'/status', ['status' => 'new', 'categoryId' => $complaints->id])->assertOk();
        // Pelaku dan akun lain di luar kategori tujuan kehilangan barisnya; pemilik kategori punya baris lama + "dipindahkan".
        $this->assertSame([0, 0, 2], [$rows($triage), $rows($bystander), $rows($owner)]);
    }

    /** Alamat yang tidak akan lolos penyaring pengiriman ditolak saat disimpan; super admin tidak disimpan sebagai akun terpilih. */
    public function test_category_rejects_undeliverable_addresses_and_ignores_super_admins_in_the_account_list(): void
    {
        $admin = $this->adminWith(['settings']);
        $member = $this->adminWith(['messages']);
        $super = $this->superAdmin();

        $this->actingAs($admin)->postJson('/api/v1/admin/contact-categories', ['name' => ['id' => 'Uji'], 'emails' => ['marketing@ptikn', 'tim@ptikn.com']])
            ->assertStatus(422)->assertJsonValidationErrors(['emails.0']);

        $id = $this->actingAs($admin)->postJson('/api/v1/admin/contact-categories', ['name' => ['id' => 'Uji'], 'emails' => ['tim@ptikn.com'], 'adminIds' => [$member->id, $super->id]])
            ->assertCreated()->json('data.id');
        $this->assertSame([$member->id], ContactCategory::findOrFail($id)->admins()->pluck('users.id')->map(fn ($v) => (int) $v)->all());

        // Hanya super admin yang dikirim: kategori kembali terbuka untuk semua admin modul messages.
        $this->actingAs($admin)->putJson('/api/v1/admin/contact-categories/'.$id, ['name' => ['id' => 'Uji'], 'adminIds' => [$super->id]])->assertOk();
        $this->assertSame(0, ContactCategory::findOrFail($id)->admins()->count());
    }
}
