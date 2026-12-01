<style>
.retailer-ac-wrap {
    position: relative;
}
.retailer-ac-list {
    position: absolute;
    top: 100%;
    left: 0;
    right: 0;
    z-index: 60;
    background: var(--card-bg, #ffffff);
    border: 1px solid var(--border-color, #d1d5db);
    border-radius: 8px;
    box-shadow: 0 10px 25px rgba(0,0,0,0.12);
    max-height: 240px;
    overflow-y: auto;
    margin-top: 4px;
    display: none;
}
.retailer-ac-item {
    padding: 9px 12px;
    cursor: pointer;
    font-size: 13px;
    border-bottom: 1px solid rgba(0,0,0,0.05);
    display: flex;
    align-items: center;
    justify-content: space-between;
}
.retailer-ac-item:hover, .retailer-ac-item.active {
    background: rgba(22, 163, 74, 0.1);
}
.retailer-ac-add {
    padding: 10px 12px;
    cursor: pointer;
    font-size: 13px;
    font-weight: 600;
    color: #15803d;
    background: rgba(22, 163, 74, 0.08);
    border-top: 1px solid var(--border-color, #d1d5db);
}
.retailer-ac-add:hover {
    background: rgba(22, 163, 74, 0.16);
}
</style>

<script>
(function() {
    const retailersList = @json($retailers ?? []);
    const input = document.getElementById('retailer_name');
    const dropdown = document.getElementById('retailer_ac_dropdown');
    if (!input || !dropdown) return;

    function showNewRetailerPopout(name) {
        if (typeof showToast === 'function') {
            showToast('New retailer added: "' + name + '"', 'success', 6000);
        }
    }

    @if(session('new_retailer_added'))
        document.addEventListener('DOMContentLoaded', function() {
            showNewRetailerPopout(@json(session('new_retailer_added')));
        });
    @endif

    async function addNewRetailer(rawName) {
        const clean = rawName.trim().replace(/\s+/g, ' ').toUpperCase();
        if (!clean) return;
        input.value = clean;
        dropdown.style.display = 'none';

        try {
            const res = await safeFetchJson("{{ route('retailers.store') }}", {
                method: 'POST',
                body: JSON.stringify({ name: clean })
            });
            if (res && res.success) {
                if (!retailersList.includes(res.name)) {
                    retailersList.push(res.name);
                    retailersList.sort();
                }
                input.value = res.name;
                if (res.created) {
                    showNewRetailerPopout(res.name);
                }
            }
        } catch (err) {
            // Even if offline/transient, store()/update() will auto-add on submit
        }
    }

    function renderSuggestions() {
        const q = input.value.trim().replace(/\s+/g, ' ').toUpperCase();
        const matches = q === ''
            ? retailersList.slice(0, 30)
            : retailersList.filter(r => r.includes(q)).slice(0, 30);

        dropdown.innerHTML = '';

        matches.forEach(name => {
            const div = document.createElement('div');
            div.className = 'retailer-ac-item';
            div.textContent = name;
            div.addEventListener('mousedown', function(e) {
                e.preventDefault();
                input.value = name;
                dropdown.style.display = 'none';
            });
            dropdown.appendChild(div);
        });

        const exactExists = q !== '' && retailersList.some(r => r === q);
        if (q !== '' && !exactExists) {
            const addDiv = document.createElement('div');
            addDiv.className = 'retailer-ac-add';
            addDiv.textContent = '+ Add new retailer: "' + q + '"';
            addDiv.addEventListener('mousedown', function(e) {
                e.preventDefault();
                addNewRetailer(q);
            });
            dropdown.appendChild(addDiv);
        }

        dropdown.style.display = dropdown.children.length > 0 ? 'block' : 'none';
    }

    input.setAttribute('autocomplete', 'off');
    input.addEventListener('focus', renderSuggestions);
    input.addEventListener('input', renderSuggestions);
    input.addEventListener('blur', function() {
        setTimeout(() => { dropdown.style.display = 'none'; }, 180);
    });
})();
</script>
