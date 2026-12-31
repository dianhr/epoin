import pandas as pd

# Path file Excel dari dapodik
excel_path = 'dapodik/daftar_pd-SMKN 1 CIKAMPEK-2026-09-01 07_43_55 2157.xlsx'

try:
    # Baca file Excel
    df = pd.read_excel(excel_path)
    
    print("📋 Berhasil membaca file Excel!")
    print("\nDaftar kolom yang tersedia:")
    for col in df.columns:
        print(f"- {col}")
    
    print("\n📊 Total siswa dalam file:", len(df))
    print("\n5 data siswa pertama:")
    print(df.head().to_string())
    
except Exception as e:
    print(f"❌ Error membaca file: {str(e)}")