# TODO: Add Excel Import Feature to input_ujian_praktek.php



## Completed Steps:
- [x] 1. Create TODO.md
- [x] 2. Add import UI section (file upload + preview button) after filters
- [x] 3. Implement preview logic (parse Excel, validate headers/NIS, show preview table)
- [x] 4. Implement process import (use existing save logic for bulk data)
- [x] 5. Add error handling & success messages
- [x] 6. Final fixes (hidden fields)

**Feature Summary:**
- Excel import based on active filters (kelas/mapel/semester/tahun)
- Preview + confirm workflow
- Validates NIS against current kelas, headers against item names
- Full upsert/delete support matching manual input
- PhpSpreadsheet integrated

Files changed: `guru/input_ujian_praktek.php`, `guru/TODO_import_excel_ujian_praktek.md`
