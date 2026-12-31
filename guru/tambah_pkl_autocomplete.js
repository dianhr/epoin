document.addEventListener('DOMContentLoaded', function () {
  const siswaSearch = document.getElementById('siswa_search');
  const siswaSuggestions = document.getElementById('siswa_suggestions');
  const idSiswaInput = document.getElementById('id_siswa');

  const perusahaanSearch = document.getElementById('perusahaan_search');
  const perusahaanSuggestions = document.getElementById('perusahaan_suggestions');
  const idPerusahaanInput = document.getElementById('id_perusahaan');

  siswaSearch.addEventListener('input', function () {
    const query = this.value.trim();
    if (query.length < 2) {
      siswaSuggestions.innerHTML = '';
      siswaSuggestions.style.display = 'none';
      idSiswaInput.value = '';
      return;
    }

    fetch(`../autocomplete/siswa_search.php?q=${encodeURIComponent(query)}`)
      .then(response => response.json())
      .then(data => {
        siswaSuggestions.innerHTML = '';
        if (data.length === 0) {
          siswaSuggestions.style.display = 'none';
          return;
        }
        data.forEach(item => {
          const div = document.createElement('div');
          div.classList.add('list-group-item', 'list-group-item-action');
          div.textContent = `${item.nama_siswa} - ${item.nama_kelas || ''}`;
          div.dataset.id = item.id_siswa;
          div.addEventListener('click', function () {
            siswaSearch.value = this.textContent;
            idSiswaInput.value = this.dataset.id;
            siswaSuggestions.innerHTML = '';
            siswaSuggestions.style.display = 'none';
          });
          siswaSuggestions.appendChild(div);
        });
        siswaSuggestions.style.display = 'block';
      })
      .catch(() => {
        siswaSuggestions.innerHTML = '';
        siswaSuggestions.style.display = 'none';
      });
  });

  perusahaanSearch.addEventListener('input', function () {
    const query = this.value.trim();
    if (query.length < 2) {
      perusahaanSuggestions.innerHTML = '';
      perusahaanSuggestions.style.display = 'none';
      idPerusahaanInput.value = '';
      return;
    }

    fetch(`../autocomplete/perusahaan_search.php?q=${encodeURIComponent(query)}`)
      .then(response => response.json())
      .then(data => {
        perusahaanSuggestions.innerHTML = '';
        if (data.length === 0) {
          perusahaanSuggestions.style.display = 'none';
          return;
        }
        data.forEach(item => {
          const div = document.createElement('div');
          div.classList.add('list-group-item', 'list-group-item-action');
          div.textContent = item.nama_perusahaan;
          div.dataset.id = item.id_perusahaan;
          div.addEventListener('click', function () {
            perusahaanSearch.value = this.textContent;
            idPerusahaanInput.value = this.dataset.id;
            perusahaanSuggestions.innerHTML = '';
            perusahaanSuggestions.style.display = 'none';
          });
          perusahaanSuggestions.appendChild(div);
        });
        perusahaanSuggestions.style.display = 'block';
      })
      .catch(() => {
        perusahaanSuggestions.innerHTML = '';
        perusahaanSuggestions.style.display = 'none';
      });
  });

  document.addEventListener('click', function (e) {
    if (!siswaSuggestions.contains(e.target) && e.target !== siswaSearch) {
      siswaSuggestions.innerHTML = '';
      siswaSuggestions.style.display = 'none';
    }
    if (!perusahaanSuggestions.contains(e.target) && e.target !== perusahaanSearch) {
      perusahaanSuggestions.innerHTML = '';
      perusahaanSuggestions.style.display = 'none';
    }
  });
});
