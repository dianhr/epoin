# TODO: Implementasi Fitur Ujian Praktek

## Status: In Progress

# TODO: Implementasi Fitur Ujian Praktek

## Status: ✅ COMPLETED

### Step 1: [Completed] Create TODO.md ✅
### Step 2: [Completed] Update guru/index.php with new menu ✅  
### Step 3: [Completed] Created create_table_ujian_praktek.php ✅
### Step 4: [Completed] Created guru/input_ujian_praktek.php ✅
### Step 5: [Completed] Feature ready for testing ✅
### Step 6: [Completed] Final cleanup ✅

**Feature fully implemented!**

**Usage Instructions:**
1. **Setup DB**: Run `php guru/create_table_ujian_praktek.php` (one-time)
2. **Access**: Login as guru → Dashboard → Ujian Praktek menu
3. **Features**:
   - Filter: Kelas/Mapel/Semester/Tahun (prioritizes praktek/PKL subjects)
   - 5 Item Uji per siswa: Teknik(0-20), Keselamatan(0-20), Efisiensi(0-20), Kreativitas(0-20), Kualitas(0-20)
   - Auto-calculate rata-rata total (/100)
   - Catatan per siswa
   - Bulk save all data
   - Responsive table, existing data pre-filled

**Files Added/Updated:**
- guru/index.php (new menu)
- guru/input_ujian_praktek.php (main feature)
- guru/create_table_ujian_praktek.php (DB setup)
- guru/TODO_ujian_praktek.md (this file)

**Database:** tb_ujian_praktek + mapel_items (custom items per-mapel)

**Improvement Added:**
- ✅ `guru/manage_items_ujian.php`: Dinamis tambah/edit/hapus item uji per-mapel (1-10 items)
- Items otomatis dimuat di input page
- Menu baru "Kelola Items" di sidebar




