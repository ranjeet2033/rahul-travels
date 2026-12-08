'use strict';
const menu = document.querySelector('#menu');
menu.addEventListener('click', () => {
  menu.setAttribute('aria-expanded', document.querySelector('#nav').classList.toggle('open'));
});
document.querySelectorAll('.booking').forEach(box => {
  const form = box.querySelector('form');
  function switchMode(mode) {
    form.elements.mode.value = mode;
    box.querySelectorAll('[data-mode]').forEach(b => b.setAttribute('aria-pressed', b.dataset.mode === mode));
    const visible = {dest: mode !== 'local', return: mode === 'roundtrip', local: mode === 'local', seats: mode === 'shared'};
    Object.entries(visible).forEach(([key, show]) => box.querySelectorAll('[data-' + key + ']').forEach(label => {
      label.hidden = !show;
      const input = label.querySelector('input,select');
      input.disabled = !show;
      input.required = show;
    }));
    form.querySelector('.primary').textContent = {oneway:'Find available cabs', roundtrip:'Search round trip', local:'Find rental cabs', shared:'Find shared rides'}[mode] + ' →';
    form.elements.to.setCustomValidity('');
  }
  box.querySelectorAll('[data-mode]').forEach(b => b.addEventListener('click', () => switchMode(b.dataset.mode)));
  switchMode(form.elements.mode.value);
  form.addEventListener('change', () => {
    const same = form.elements.to.value && form.elements.from.value === form.elements.to.value && !form.elements.to.disabled;
    form.elements.to.setCustomValidity(same ? 'Choose a different destination city.' : '');
    form.elements.return.min = form.elements.date.value;
  });
});
const search = document.querySelector('#tripSearch');
if (search) {
  const scope = document.querySelector('#scope');
  const filter = () => {
    const rows = [...document.querySelectorAll('.trip[data-filter]')];
    rows.forEach(row => row.hidden = !row.dataset[scope.value].includes(search.value.trim().toLowerCase()));
    document.querySelector('#emptyTrips').hidden = rows.some(row => !row.hidden);
  };
  search.addEventListener('input', filter);
  scope.addEventListener('change', filter);
}
document.querySelectorAll('[data-cat]').forEach(button => button.addEventListener('click', () => {
  const cards = [...document.querySelectorAll('.vehicle')];
  cards.forEach(card => card.hidden = button.dataset.cat !== 'All' && card.dataset.category !== button.dataset.cat);
  document.querySelectorAll('[data-cat]').forEach(b => b.setAttribute('aria-pressed', b === button));
  document.querySelector('#noCars').hidden = cards.some(card => !card.hidden);
}));
const share = document.querySelector('#shareTrip');
let selectedTrip;
document.querySelectorAll('.printTrip').forEach(button => button.addEventListener('click', () => {
  selectedTrip = button.closest('.trip');
  document.querySelector('#shareSummary').textContent = selectedTrip.querySelector('strong').textContent;
  document.querySelector('#shareName').value = '';
  share.showModal();
}));
function tripLines() {
  if (!selectedTrip) return [];
  const details = [...selectedTrip.querySelectorAll(':scope > div')].map(d => d.innerText.replace(/\s+/g,' ').trim());
  const name = document.querySelector('#shareName').value.trim();
  return ['Rahul Travels', 'Sample trip itinerary', ...details, ...(name ? ['Prepared for ' + name] : [])];
}
document.querySelector('#printPdf').addEventListener('click', () => {
  const sheet = document.createElement('section');
  sheet.id = 'printSheet';
  for (const text of tripLines()) {
    const line = document.createElement('p'); line.textContent = text; sheet.append(line);
  }
  share.close(); document.body.append(sheet);
  window.addEventListener('afterprint', () => sheet.remove(), {once:true}); window.print();
});
document.querySelector('#saveJpg').addEventListener('click', () => {
  const canvas = document.createElement('canvas'); canvas.width = 1200; canvas.height = 680;
  const ctx = canvas.getContext('2d');
  ctx.fillStyle = '#14161a'; ctx.fillRect(0,0,1200,680);
  ctx.fillStyle = '#ffcb20'; ctx.fillRect(0,0,16,680);
  tripLines().forEach((text,i) => {
    ctx.fillStyle = i === 0 ? '#ffcb20' : '#ffffff';ctx.font = i === 0 ? 'bold 52px sans-serif' : '32px sans-serif';
    ctx.fillText(text,65,95+i*80,1070);
  });
  canvas.toBlob(blob => {
    if (!blob) return;
    const a = document.createElement('a'); const objectUrl = URL.createObjectURL(blob);
    a.href = objectUrl; a.download = 'rahul-travels-trip.jpg'; a.click(); setTimeout(() => URL.revokeObjectURL(objectUrl),5000);
  },'image/jpeg',0.92);
});
