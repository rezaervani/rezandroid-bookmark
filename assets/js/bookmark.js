document.addEventListener('DOMContentLoaded', () => {
    
    // ======================================================================
    // 1. Logika untuk Tombol Toggle Bookmark (di dalam Artikel Web)
    // ======================================================================
    const btn = document.getElementById('rez-bookmark-btn');
    const loading = document.getElementById('rez-bookmark-loading');
    
    if (btn) {
        btn.addEventListener('click', async function(e) {
            e.preventDefault();
            
            const postId = this.getAttribute('data-post-id');
            loading.style.display = 'inline';
            btn.disabled = true;

            try {
                // rezBookmarkData dikirim dari wp_localize_script di class-ui.php
                const response = await fetch(rezBookmarkData.apiUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': rezBookmarkData.nonce
                    },
                    body: JSON.stringify({ post_id: postId })
                });

                const data = await response.json();
                
                loading.style.display = 'none';
                btn.disabled = false;
                
                if (data.success) {
                    if (data.action === 'added') {
                        btn.innerHTML = '★ Tersimpan di Daftar Bacaan';
                        btn.classList.add('is-bookmarked');
                        btn.style.color = '#0073aa';
                    } else {
                        btn.innerHTML = '☆ Simpan ke Daftar Bacaan';
                        btn.classList.remove('is-bookmarked');
                        btn.style.color = '#333';
                    }
                } else {
                    alert('Gagal memproses bookmark.');
                }
            } catch (error) {
                loading.style.display = 'none';
                btn.disabled = false;
                console.error('Error:', error);
            }
        });
    }

    // ======================================================================
    // 2. Logika untuk Tombol Hapus (di Halaman Dashboard Shortcode)
    // ======================================================================
    const removeButtons = document.querySelectorAll('.rez-remove-bookmark-btn');
    
    removeButtons.forEach(button => {
        button.addEventListener('click', async function(e) {
            e.preventDefault();
            
            // Berikan konfirmasi sebelum menghapus agar tidak kepencet tidak sengaja
            if (!confirm('Hapus artikel ini dari daftar bacaan?')) return;

            const postId = this.getAttribute('data-post-id');
            const listItem = document.getElementById('rez-bookmark-item-' + postId);
            
            // Ubah teks tombol menjadi indikator loading
            const originalText = this.innerHTML;
            this.innerHTML = 'Menghapus...';
            this.disabled = true;

            try {
                // Tembak endpoint API yang sama (Toggle akan otomatis menghapus jika ID sudah ada)
                const response = await fetch(rezBookmarkData.apiUrl, {
                    method: 'POST',
                    headers: { 
                        'Content-Type': 'application/json', 
                        'X-WP-Nonce': rezBookmarkData.nonce 
                    },
                    body: JSON.stringify({ post_id: postId }) 
                });

                const data = await response.json();
                
                if (data.success && data.action === 'removed') {
                    // Beri efek animasi transisi memudar sebelum elemen dihapus dari layar
                    listItem.style.opacity = '0';
                    setTimeout(() => {
                        listItem.remove();
                        
                        // Cek jika list sudah kosong semua, reload halaman agar memunculkan pesan "Kosong"
                        const remainingItems = document.querySelectorAll('.rez-remove-bookmark-btn');
                        if (remainingItems.length === 0) {
                            location.reload(); 
                        }
                    }, 300);
                } else {
                    this.innerHTML = originalText;
                    this.disabled = false;
                    alert('Gagal menghapus daftar bacaan.');
                }
            } catch (error) {
                this.innerHTML = originalText;
                this.disabled = false;
                console.error('Error:', error);
            }
        });
    });
});