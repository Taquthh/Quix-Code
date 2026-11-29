/*
 * SortableJS hanya dibutuhkan papan tiket revisi (admin). Dimuat dinamis supaya halaman publik
 * tidak mengunduh dan mengurai pustaka itu (T6-06: Lighthouse mobile >= 90, LCP < 2,5 dtk).
 */
let sortableLoader = null;

const loadSortable = () => {
    sortableLoader ??= import('sortablejs').then((module) => module.default);

    return sortableLoader;
};

const initializeTicketBoards = async () => {
    const boards = [...document.querySelectorAll('[data-ticket-board]')].filter(
        (board) => board.dataset.sortableReady !== 'true',
    );

    if (boards.length === 0) return;

    const Sortable = await loadSortable();

    boards.forEach((board) => {
        if (board.dataset.sortableReady === 'true') return;
        board.dataset.sortableReady = 'true';

        new Sortable(board, {
            animation: 160,
            draggable: '[data-ticket-id]',
            handle: '[data-drag-handle]',
            group: 'revision-tickets',
            ghostClass: 'opacity-40',
            onEnd: (event) => {
                const targetBoard = event.to;
                const componentRoot = targetBoard.closest('[wire\\:id]');
                const componentId = componentRoot?.getAttribute('wire:id');
                const component = componentId ? window.Livewire?.find(componentId) : null;

                if (!component) return;

                const ticketIds = [...targetBoard.querySelectorAll('[data-ticket-id]')]
                    .map((ticket) => ticket.dataset.ticketId);

                component.call('reorderTickets', targetBoard.dataset.status, ticketIds);
            },
        });
    });
};

document.addEventListener('livewire:init', initializeTicketBoards);
document.addEventListener('livewire:navigated', initializeTicketBoards);
