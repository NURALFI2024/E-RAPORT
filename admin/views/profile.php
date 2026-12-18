    <div class="page-heading"><div><h2>Profil Madrasah</h2><p>Kelola identitas, alamat, dan pimpinan madrasah.</p></div></div>
    <div class="institution-profile-grid">
        <div class="institution-profile-side">
            <section class="institution-card">
                <div class="institution-logo"><img src="../assets/logo-kemenag.png" alt="Logo Kementerian Agama"></div>
                <h2><?= e($schoolProfile['school_name']) ?></h2>
                <p>Profil operator madrasah</p>
            </section>
            <section class="panel password-panel">
                <div class="panel-head"><div><h3>Ubah Password</h3><p>Perbarui kata sandi akun operator</p></div></div>
                <form method="post" class="form-stack">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="change_operator_password">
                    <input type="hidden" name="return_tab" value="profile">
                    <label>Password saat ini<input type="password" name="current_password" autocomplete="current-password" required></label>
                    <label>Password baru<input type="password" name="new_password" minlength="8" maxlength="72" autocomplete="new-password" required></label>
                    <label>Konfirmasi password baru<input type="password" name="confirm_password" minlength="8" maxlength="72" autocomplete="new-password" required></label>
                    <button class="button primary">Simpan password</button>
                </form>
            </section>
        </div>
        <div class="institution-profile-main">
            <section class="profile-warning"><b>Info perubahan data</b><p>Perbarui data madrasah di bawah ini jika terdapat perubahan nama, alamat, atau kepala madrasah. Pastikan data yang disimpan sudah benar.</p></section>
            <form method="post" class="panel institution-form">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="update_school_profile">
                <input type="hidden" name="return_tab" value="profile">
                <div class="panel-head"><div><h3>Identitas dan alamat madrasah</h3><p>Informasi yang digunakan pada aplikasi</p></div></div>
                <div class="form-grid">
                    <label class="span-2">Nama madrasah<input name="school_name" maxlength="150" value="<?= e($schoolProfile['school_name']) ?>" required></label>
                    <label>NSM<input name="nsm" maxlength="30" value="<?= e($schoolProfile['nsm']) ?>"></label>
                    <label>NPSN<input name="npsn" maxlength="30" value="<?= e($schoolProfile['npsn']) ?>"></label>
                    <label class="span-2">Alamat<textarea name="address" maxlength="255" rows="2"><?= e($schoolProfile['address']) ?></textarea></label>
                    <label>Kecamatan<input name="district" maxlength="100" value="<?= e($schoolProfile['district']) ?>"></label>
                    <label>Kabupaten / Kota<input name="regency" maxlength="100" value="<?= e($schoolProfile['regency']) ?>"></label>
                    <label class="span-2">Provinsi<input name="province" maxlength="100" value="<?= e($schoolProfile['province']) ?>"></label>
                </div>
                <div class="profile-section-divider"><h3>Pimpinan</h3><p>Data kepala madrasah</p></div>
                <div class="form-grid">
                    <label class="span-2">Nama kepala madrasah<input name="headmaster_name" maxlength="120" value="<?= e($schoolProfile['headmaster_name']) ?>"></label>
                    <label class="span-2">NIP kepala madrasah<input name="headmaster_employee_number" maxlength="30" value="<?= e($schoolProfile['headmaster_employee_number']) ?>"></label>
                </div>
                <div class="form-actions"><button class="button primary">Simpan profil madrasah</button></div>
            </form>
        </div>
    </div>
