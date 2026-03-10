<script src="https://js.pusher.com/7.2.0/pusher.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/@joeattardi/emoji-button@3.0.3/dist/index.min.js"></script>
<script >
    // Gloabl Chatify variables from PHP to JS
    window.chatify = {
        name: "{{ config('chatify.name') }}",
        sounds: {!! json_encode(config('chatify.sounds')) !!},
        allowedImages: {!! json_encode(config('chatify.attachments.allowed_images')) !!},
        allowedFiles: {!! json_encode(config('chatify.attachments.allowed_files')) !!},
        maxUploadSize: {{ Chatify::getMaxUploadSize() }},
        pusher: {!! json_encode(config('chatify.pusher')) !!},
        pusherAuthEndpoint: '{{route("pusher.auth")}}'
    };
    window.chatify.allAllowedExtensions = chatify.allowedImages.concat(chatify.allowedFiles);
</script>
<script src="{{ asset('js/chatify/utils.js') }}"></script>
<script src="{{ asset('js/chatify/code.js') }}"></script>

{{-- Phase 3.1: Stagger animations and empty states --}}
<script>
document.addEventListener('DOMContentLoaded', function() {
    // Apply stagger delays to contact list items
    function applyStaggerDelays() {
        const items = document.querySelectorAll('.messenger-list-item');
        items.forEach((item, index) => {
            item.style.setProperty('--stagger-delay', index);
        });
    }

    // Check and show/hide empty states
    function updateEmptyStates() {
        // Favorites empty state
        const favoritesContainer = document.querySelector('.messenger-favorites');
        const favoritesEmpty = document.querySelector('.p3-favorites-empty');
        if (favoritesContainer && favoritesEmpty) {
            const hasFavorites = favoritesContainer.querySelector('table') && 
                                favoritesContainer.querySelector('table').children.length > 0;
            favoritesEmpty.style.display = hasFavorites ? 'none' : 'block';
        }

        // Conversations empty state
        const contactsContainer = document.querySelector('.listOfContacts');
        const conversationsEmpty = document.querySelector('.p3-conversations-empty');
        if (contactsContainer && conversationsEmpty) {
            const hasConversations = contactsContainer.querySelector('table') && 
                                    contactsContainer.querySelector('table').children.length > 0;
            conversationsEmpty.style.display = hasConversations ? 'none' : 'block';
        }

        // Search empty state
        const searchRecords = document.querySelector('.search-records');
        const searchEmpty = document.querySelector('.p3-search-empty');
        if (searchRecords && searchEmpty) {
            const hasResults = searchRecords.querySelector('table') && 
                              searchRecords.querySelector('table').children.length > 0;
            const isSearching = !searchRecords.querySelector('.message-hint');
            searchEmpty.style.display = (isSearching && !hasResults) ? 'block' : 'none';
        }
    }

    // Initial setup
    applyStaggerDelays();
    updateEmptyStates();

    // Re-apply on list updates (using MutationObserver)
    const listsContainer = document.querySelector('.listOfContacts');
    const favoritesContainer = document.querySelector('.messenger-favorites');
    const searchContainer = document.querySelector('.search-records');

    if (listsContainer) {
        new MutationObserver(() => {
            applyStaggerDelays();
            updateEmptyStates();
        }).observe(listsContainer, { childList: true, subtree: true });
    }

    if (favoritesContainer) {
        new MutationObserver(() => {
            updateEmptyStates();
        }).observe(favoritesContainer, { childList: true, subtree: true });
    }

    if (searchContainer) {
        new MutationObserver(() => {
            updateEmptyStates();
        }).observe(searchContainer, { childList: true, subtree: true });
    }
});
</script>
