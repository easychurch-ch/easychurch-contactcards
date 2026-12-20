// Büchlein-Fenster: Klick auf die Karte blättert weiter, nach der Rückseite schliesst es.
const book = document.getElementById('book');
const stage = book.querySelector('.stage');
const prev = book.querySelector('.prev');
let pages = [];
let current = 0;

function show(index) {
    if (index >= pages.length) {
        book.close();
        return;
    }
    current = Math.max(0, index);
    stage.replaceChildren(pages[current]);
    prev.disabled = current === 0;
    document.getElementById('book-page').textContent = pages[current].dataset.name + ' (' + (current + 1) + ' von ' + pages.length + ')';
}

document.querySelectorAll('.tile .open').forEach(button => button.addEventListener('click', () => {
    const template = document.getElementById('preview-' + button.dataset.card);
    pages = [...template.content.cloneNode(true).children];
    document.getElementById('book-title').textContent = template.dataset.title;
    show(0);
    book.showModal();
    stage.focus();
}));

stage.addEventListener('click', () => show(current + 1));
book.querySelector('.next').addEventListener('click', () => show(current + 1));
prev.addEventListener('click', () => show(current - 1));
book.querySelector('.close').addEventListener('click', () => book.close());
book.addEventListener('keydown', event => {
    if (event.key === 'ArrowRight') show(current + 1);
    else if (event.key === 'ArrowLeft') show(current - 1);
    // Enter und Leertaste auf der Karte blättern wie ein Klick
    else if (event.target === stage && (event.key === 'Enter' || event.key === ' ')) show(current + 1);
    else return;
    event.preventDefault();
});
