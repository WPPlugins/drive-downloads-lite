(() => {
 'use strict';
 document.addEventListener('input', e => {
  if (!e.target.matches('.ddpw-filter')) return;
  const q = e.target.value.trim().toLocaleLowerCase(), library = e.target.closest('.ddpw-library');
  if (!library) return;
  let matches = 0;
  library.querySelectorAll('.ddpw-item').forEach(row => {
   const name = row.querySelector('.ddpw-file-info strong');
   row.hidden = !name || !name.textContent.toLocaleLowerCase().includes(q);
   if (!row.hidden) matches++;
  });
  const empty = library.querySelector('.ddpw-filter-empty');
  if (empty) empty.hidden = matches !== 0;
 });
})();
