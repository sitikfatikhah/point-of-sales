# Panduan GitHub dan Sinkronisasi Git

Dokumen ini menjelaskan alur aman untuk mengambil perubahan terbaru dan mengirim perubahan lokal. Konfigurasi repository saat ini:

- `origin` — `https://github.com/chocoalano/point-of-sales.git` (tujuan push utama).
- `upstream` — `https://github.com/sitikfatikhah/point-of-sales.git` (remote lain; bukan tujuan push otomatis).
- Branch kerja utama — `main`.

Pastikan pemilik repository telah memberi akun GitHub Anda izin **write** ke remote tujuan. `git pull` tidak memberikan izin push; jika GitHub menolak push, minta akses kepada pemilik repository atau gunakan fork dan Pull Request.

## Aturan sebelum pull atau push

1. Pastikan remote dan branch tujuan benar: `git remote -v` dan `git branch -vv`.
2. Periksa perubahan lokal dengan `git status`. Commit atau simpan perubahan yang memang ingin dipertahankan sebelum sinkronisasi. Jangan menghapus perubahan yang tidak dikenal.
3. Ambil informasi remote terbaru sebelum memutuskan perlu merge atau push: gunakan `git fetch`.
4. Jika remote memiliki commit baru, gabungkan dengan `git merge` sebelum push. Skrip di bawah menggunakan merge agar commit lokal tidak ditulis ulang.
5. Jika terjadi konflik, hentikan proses, selesaikan konflik secara manual, lalu commit hasil merge. Jangan gunakan `git push --force` untuk mengatasi konflik atau penolakan.
6. Push hanya ke remote yang sudah diperiksa. Jangan menganggap `upstream` sebagai tujuan push hanya karena namanya.
7. Pesan `permission denied` berarti akun/credential yang digunakan tidak punya akses tulis atau aksesnya belum dikonfigurasi dengan benar. Periksa akses repo dan login GitHub/Git Credential Manager; jangan menaruh token atau password di script maupun URL.
8. Setelah push, periksa `git status --short --branch` untuk memastikan branch sudah sinkron.

## Skrip PowerShell: sinkronkan `main` dengan `origin`

Simpan blok berikut sebagai `sync-main.ps1` di root repository, lalu jalankan dari PowerShell:

```powershell
param(
    [string]$Remote = "origin",
    [string]$Branch = "main"
)

$ErrorActionPreference = "Stop"

function Invoke-Git {
    param([string[]]$GitArgs)

    & git @GitArgs
    if ($LASTEXITCODE -ne 0) {
        throw "Perintah git gagal (exit $LASTEXITCODE): git $($GitArgs -join ' ')"
    }
}

$root = & git rev-parse --show-toplevel
if ($LASTEXITCODE -ne 0) {
    throw "Jalankan skrip dari dalam repository Git."
}

$currentBranch = (& git branch --show-current).Trim()
if ($LASTEXITCODE -ne 0) {
    throw "Tidak dapat membaca branch saat ini."
}
if ($currentBranch -ne $Branch) {
    throw "Branch aktif '$currentBranch', bukan '$Branch'. Pindah ke branch yang benar lalu jalankan ulang."
}

$dirty = & git status --porcelain
if ($LASTEXITCODE -ne 0) {
    throw "Tidak dapat memeriksa status repository."
}
if ($dirty) {
    throw "Working tree belum bersih. Commit atau simpan perubahan terlebih dahulu; skrip tidak mengubah perubahan lokal."
}

$fetchUrl = (& git remote get-url $Remote).Trim()
if ($LASTEXITCODE -ne 0) {
    throw "Remote '$Remote' tidak ditemukan."
}
$pushUrl = (& git remote get-url --push $Remote).Trim()
if ($LASTEXITCODE -ne 0) {
    throw "Tidak dapat membaca URL push untuk remote '$Remote'."
}

Write-Host "Repository: $($root.Trim())"
Write-Host "Remote fetch: $fetchUrl"
Write-Host "Remote push : $pushUrl"
Write-Host "Branch      : $Branch"

Invoke-Git -GitArgs @(
    "fetch",
    "--prune",
    $Remote,
    "refs/heads/${Branch}:refs/remotes/${Remote}/${Branch}"
)

$trackingRef = "$Remote/$Branch"
$counts = & git rev-list --left-right --count "HEAD...$trackingRef"
if ($LASTEXITCODE -ne 0) {
    throw "Tidak dapat membandingkan branch lokal dengan $trackingRef."
}
$parts = ($counts -join " ").Trim() -split "\s+"
$behind = [int]$parts[1]

if ($behind -gt 0) {
    Write-Host "Menggabungkan $behind commit terbaru dari $trackingRef..."
    Invoke-Git -GitArgs @("merge", "--no-edit", $trackingRef)
}

$aheadAfterMerge = & git rev-list --count "$trackingRef..HEAD"
if ($LASTEXITCODE -ne 0) {
    throw "Tidak dapat menghitung commit yang akan dikirim."
}
$aheadAfterMerge = [int]$aheadAfterMerge

if ($aheadAfterMerge -gt 0) {
    $confirmation = Read-Host "Ketik PUSH untuk mengirim $aheadAfterMerge commit ke $pushUrl"
    if ($confirmation -cne "PUSH") {
        throw "Push dibatalkan. Perubahan lokal tetap tersimpan."
    }
    Invoke-Git -GitArgs @("push", $Remote, "${Branch}:${Branch}")
} else {
    Write-Host "Branch lokal sudah sinkron dengan $trackingRef; tidak ada commit untuk dikirim."
}

Invoke-Git -GitArgs @("status", "--short", "--branch")
```

Contoh penggunaan:

```powershell
.\sync-main.ps1
```

Untuk remote/branch lain, tentukan nilainya secara eksplisit, misalnya:

```powershell
.\sync-main.ps1 -Remote origin -Branch main
```

Jika merge berhenti karena konflik, skrip sengaja tidak meneruskan push. Selesaikan konflik, `git add` file yang sudah diperbaiki, lalu `git commit` untuk menyelesaikan merge. Jalankan skrip kembali setelah working tree bersih.