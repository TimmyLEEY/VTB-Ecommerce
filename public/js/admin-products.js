document.addEventListener('DOMContentLoaded', () => {

    const form = document.getElementById('vp-product-form');

    if (!form) return;

    const nameInput = document.getElementById('vp-name');

    const slugInput = document.getElementById('vp-slug');

    const skuInput = document.getElementById('vp-sku');

    const variantList = document.getElementById('vp-variant-list');

    const variantData = document.getElementById('vp-variant-data');

    const imageInput = document.getElementById('vp-image-input');

    const imagePreview = document.getElementById('vp-new-images');

    let nextIndex = 0;

    let slugEdited = Boolean(slugInput.value);

    let previewUrls = [];

    let restoringVariants = true;


    /*
|--------------------------------------------------------------------------
| Dynamic Image Colour Assignment
|--------------------------------------------------------------------------
*/

function normalizeColor(value) {

    return String(value ?? '').trim().toLowerCase();

}

function getVariantColors() {

    const colors = new Map();

    variantList.querySelectorAll(
        'input[name$="[color]"]'
    ).forEach(input => {

        const name = input.value.trim();

        const key = normalizeColor(name);

        if (key && !colors.has(key)) {

            colors.set(key, name);

        }

    });

    return [...colors.values()].sort(
        (a, b) => a.localeCompare(b)
    );

}

function populateImageColorSelect(
    select,
    selectedValue = select.value
) {

    const colors = getVariantColors();

    const previousValue = normalizeColor(selectedValue);

    select.replaceChildren();

    const placeholder = document.createElement('option');

    placeholder.value = '';

    placeholder.textContent = 'Select image colour';

    placeholder.disabled = true;

    select.appendChild(placeholder);

    const general = document.createElement('option');

    general.value = '__general__';

    general.textContent = 'General image — All colours';

    select.appendChild(general);

    let matchedValue = '';

    colors.forEach(color => {

        const option = document.createElement('option');

        option.value = color;

        option.textContent = color;

        select.appendChild(option);

        if (normalizeColor(color) === previousValue) {

            matchedValue = color;

        }

    });

    if (previousValue === '__general__') {

        select.value = '__general__';

    } else {

        select.value = matchedValue;

    }

}
function refreshImageColorSelects() {

    if (restoringVariants) return;

    form.querySelectorAll(
        'select[data-image-color]'
    ).forEach(select => {

        const selectedValue =
            select.dataset.initialColor ?? select.value;

        populateImageColorSelect(
            select,
            selectedValue
        );

        delete select.dataset.initialColor;

    });

}
    /*
    |--------------------------------------------------------------------------
    | Slug Generation
    |--------------------------------------------------------------------------
    */

    function slugify(value) {

        return String(value)
            .normalize('NFKD')
            .replace(/[\u0300-\u036f]/g, '')
            .toLowerCase()
            .trim()
            .replace(/[^a-z0-9]+/g, '-')
            .replace(/^-+|-+$/g, '');

    }

    nameInput.addEventListener('input', () => {

        if (!slugEdited) {

            slugInput.value = slugify(nameInput.value);

        }

    });

    slugInput.addEventListener('input', () => {

        slugEdited = Boolean(slugInput.value);

    });

    /*
    |--------------------------------------------------------------------------
    | Variant Helpers
    |--------------------------------------------------------------------------
    */

    function makeSku(size, color) {

        const base = skuInput.value.trim().toUpperCase();

        return [
            base,
            slugify(color).toUpperCase(),
            slugify(size).toUpperCase()
        ].filter(Boolean).join('-');

    }

    function getColorHex(color) {

        const colors = {

            black: '#141414',
            white: '#ffffff',
            cream: '#e8dfce',
            pink: '#dba6b7',
            charcoal: '#454545',
            grey: '#808080',
            gray: '#808080',
            red: '#b52d35',
            blue: '#2549b5',
            navy: '#17263e',
            green: '#35694c',
            brown: '#795548',
            beige: '#d5c5a9',
            orange: '#e87524',
            yellow: '#e6c844',
            purple: '#7950a2',

        };

        return colors[
            String(color).toLowerCase().trim()
        ] || '#808080';

    }

    function refreshIcons() {

        if (window.lucide) {

            window.lucide.createIcons();

        }

    }

    function createField(
        label,
        fieldName,
        value,
        options = {}
    ) {

        const wrapper = document.createElement('div');

        wrapper.className = 'vp-field';

        const labelElement = document.createElement('label');

        labelElement.textContent = label;

        const input = document.createElement('input');

        input.name = fieldName;

        input.type = options.type || 'text';

        input.value = value ?? '';

        if (options.required) {

            input.required = true;

        }

        if (options.readonly) {

            input.readOnly = true;

        }

        if (options.maxLength) {

            input.maxLength = options.maxLength;

        }

        if (options.min !== undefined) {

            input.min = options.min;

        }

        if (options.max !== undefined) {

            input.max = options.max;

        }

        if (options.step !== undefined) {

            input.step = options.step;

        }

        input.id = fieldName.replace(
            /[^a-zA-Z0-9_-]/g, '-'
        );

        labelElement.htmlFor = input.id;

        wrapper.append(labelElement, input);

        return {
            wrapper,
            input
        };

    }

    /*
    |--------------------------------------------------------------------------
    | Dynamic Variant Cards
    |--------------------------------------------------------------------------
    */

    function addVariant(data = {}) {

        if (variantList.children.length >= 100) {

            alert('A product can have a maximum of 100 variants.');

            return;

        }

        const index = nextIndex++;

        const prefix = `variants[${index}]`;

        const existing = Boolean(data.id);

        const card = document.createElement('div');

        card.className = 'vp-variant-card';

        const top = document.createElement('div');

        top.className = 'vp-variant-top';

        const heading = document.createElement('strong');

        heading.textContent = existing

            ? `${data.color} / ${data.size}`

            : 'New variant';

        top.appendChild(heading);

        if (!existing) {

            const remove = document.createElement('button');

            remove.type = 'button';

            remove.className = 'vp-icon-button';

            remove.title = 'Remove variant';

            remove.setAttribute(
                'aria-label',
                'Remove new variant'
            );

            remove.innerHTML = '<i data-lucide="trash-2"></i>';

           remove.addEventListener('click', () => {

    card.remove();

    refreshImageColorSelects();

});

            top.appendChild(remove);

        }

        if (existing) {

            const id = document.createElement('input');

            id.type = 'hidden';

            id.name = `${prefix}[id]`;

            id.value = data.id;

            card.appendChild(id);

        }

        const grid = document.createElement('div');

        grid.className = 'vp-variant-grid';

        const size = createField(
            'Size *',
            `${prefix}[size]`,
            data.size,
            {
                required: true,
                readonly: existing,
                maxLength: 30
            }
        );

        const color = createField(
            'Colour *',
            `${prefix}[color]`,
            data.color,
            {
                required: true,
                readonly: existing,
                maxLength: 50
            }
        );

        const colorHex = createField(
            'Colour swatch',
            `${prefix}[color_hex]`,
            data.color_hex || getColorHex(data.color || ''),
            {
                type: 'color'
            }
        );

        const sku = createField(
            'Variant SKU *',
            `${prefix}[sku]`,
            data.sku || '',
            {
                required: true,
                readonly: existing,
                maxLength: 150
            }
        );

        const price = createField(
            'Custom price (₦)',
            `${prefix}[price]`,
            data.price,
            {
                type: 'number',
                min: '0.01',
                max: '9999999999.99',
                step: '0.01'
            }
        );

        price.input.placeholder = 'Use product price';

        const threshold = createField(
            'Low stock alert',
            `${prefix}[low_stock_threshold]`,
            data.low_stock_threshold ?? 5,
            {
                type: 'number',
                required: true,
                min: 0,
                max: 1000000,
                step: 1
            }
        );

       grid.append(
    size.wrapper,
    color.wrapper,
    colorHex.wrapper,
    sku.wrapper,
    price.wrapper,
    threshold.wrapper
);

// Initial stock is editable only for new variants.
if (!existing) {

    const initialStock = createField(
        'Initial stock quantity *',
        `${prefix}[initial_stock]`,
        data.initial_stock ?? 0,
        {
            type: 'number',
            required: true,
            min: 0,
            max: 1000000,
            step: 1
        }
    );

    grid.appendChild(initialStock.wrapper);

}

        const footer = document.createElement('div');

        footer.className = 'vp-variant-footer';

        const stock = document.createElement('span');

       stock.textContent = existing

    ? `Stock: ${data.stock ?? '—'} | Reserved: ${data.reserved_stock ?? '—'}`

    : 'Initial stock will be recorded when saved.';

        const activeLabel = document.createElement('label');

        const inactiveValue = document.createElement('input');

        inactiveValue.type = 'hidden';

        inactiveValue.name = `${prefix}[is_active]`;

        inactiveValue.value = '0';

        const active = document.createElement('input');

        active.type = 'checkbox';

        active.name = `${prefix}[is_active]`;

        active.value = '1';

        active.checked = ![
            false,
            0,
            '0'
        ].includes(data.is_active);

        activeLabel.append(
            inactiveValue,
            active,
            document.createTextNode('Active variant')
        );

        footer.append(stock, activeLabel);

        card.append(top, grid, footer);

        variantList.appendChild(card);

        if (!existing) {

            let customSku = Boolean(data.sku);

            sku.input.addEventListener('input', () => {

                customSku = true;

            });

            function updateIdentity() {

                heading.textContent =

                    `${color.input.value || 'Colour'} / ${size.input.value || 'Size'}`;

                if (!customSku) {

                    sku.input.value = makeSku(
                        size.input.value,
                        color.input.value
                    );

                }

            }

            size.input.addEventListener(
                'input',
                updateIdentity
            );

          color.input.addEventListener('input', () => {

    colorHex.input.value = getColorHex(
        color.input.value
    );

    updateIdentity();

    refreshImageColorSelects();

});

            updateIdentity();

        }

        refreshIcons();

refreshImageColorSelects();

    }

    /*
    |--------------------------------------------------------------------------
    | Restore Existing Variants
    |--------------------------------------------------------------------------
    */

    let initialVariants = [];

    try {

        initialVariants = JSON.parse(
            variantData.textContent
        );

    } catch (error) {

        console.error(
            'Unable to load product variants.',
            error
        );

    }

    initialVariants.forEach(addVariant);

restoringVariants = false;

refreshImageColorSelects();

    document.getElementById('vp-add-variant')
        .addEventListener('click', () => {

            addVariant();

        });

    /*
    |--------------------------------------------------------------------------
    | Automatic Variant Generator
    |--------------------------------------------------------------------------
    */

    document.getElementById('vp-generate-button')
        .addEventListener('click', () => {

            const sizes = [...new Set(

                document.getElementById('vp-generate-sizes')
                    .value
                    .split(',')
                    .map(value => value.trim().toUpperCase())
                    .filter(Boolean)

            )];

            const colors = [...new Set(

                document.getElementById('vp-generate-colors')
                    .value
                    .split(',')
                    .map(value => value.trim())
                    .filter(Boolean)

            )];

            if (!skuInput.value.trim()) {

                alert('Enter the product SKU first.');

                skuInput.focus();

                return;

            }

            if (!sizes.length || !colors.length) {

                alert('Enter at least one size and colour.');

                return;

            }

            if (
                sizes.some(size => size.length > 30)
                || colors.some(color => color.length > 50)
            ) {

                alert('A size or colour name is too long.');

                return;

            }

            const existing = new Set();

            variantList.querySelectorAll('.vp-variant-card')
                .forEach(card => {

                    const size = card.querySelector(
                        'input[name$="[size]"]'
                    ).value;

                    const color = card.querySelector(
                        'input[name$="[color]"]'
                    ).value;

                    existing.add(
                        `${size.trim()}|${color.trim()}`.toLowerCase()
                    );

                });

            const pending = [];

            colors.forEach(color => {

                sizes.forEach(size => {

                    const key = `${size}|${color}`.toLowerCase();

                    if (existing.has(key)) return;

                    existing.add(key);

                  pending.push({
    size,
    color,
    color_hex: getColorHex(color),
    sku: makeSku(size, color),
    initial_stock: 0,
    low_stock_threshold: 5,
    is_active: true
});

                });

            });

            if (
                pending.length + variantList.children.length > 100
            ) {

                alert('The generated combinations exceed 100 variants.');

                return;

            }

            pending.forEach(addVariant);

            if (!pending.length) {

                alert('These variants already exist.');

            }

        });

    /*
    |--------------------------------------------------------------------------
    | Product Image Previews
    |--------------------------------------------------------------------------
    */

    function clearPreviews() {

        previewUrls.forEach(url => {

            URL.revokeObjectURL(url);

        });

        previewUrls = [];

        imagePreview.replaceChildren();

    }

    imageInput.addEventListener('change', () => {

        clearPreviews();

        const files = Array.from(imageInput.files || []);

        if (files.length > 10) {

            alert('Select a maximum of 10 images.');

            imageInput.value = '';

            return;

        }

        const validTypes = [
            'image/jpeg',
            'image/png',
            'image/webp'
        ];

        const invalid = files.some(file =>

            !validTypes.includes(file.type)

            || file.size > 10 * 1024 * 1024

        );

        if (invalid) {

            alert(
                'Only JPG, PNG and WebP images up to 10 MB are supported.'
            );

            imageInput.value = '';

            return;

        }

        files.forEach((file, index) => {

            const url = URL.createObjectURL(file);

            previewUrls.push(url);

            const card = document.createElement('div');

            card.className = 'vp-media-card';

            const image = document.createElement('img');

            image.src = url;

            image.alt = file.name;

            const details = document.createElement('div');

            details.className = 'vp-media-details';

            const primaryLabel = document.createElement('label');

            primaryLabel.className = 'vp-radio';

            const primary = document.createElement('input');

            primary.type = 'radio';

            primary.name = 'primary_image';

            primary.value = `new:${index}`;

            if (
                index === 0
                && !form.querySelector(
                    'input[name="primary_image"]:checked'
                )
            ) {

                primary.checked = true;

            }

            primaryLabel.append(
                primary,
                document.createTextNode('Primary image')
            );

          const color = document.createElement('select');

color.name = `image_colors[${index}]`;

color.className = 'vp-image-color-select';

color.dataset.imageColor = 'true';

color.required = true;

color.setAttribute(
    'aria-label',
    `Assign colour to ${file.name}`
);

populateImageColorSelect(color);

            const filename = document.createElement('small');

            filename.textContent = file.name;

            filename.style.overflowWrap = 'anywhere';

            details.append(
                primaryLabel,
                color,
                filename
            );

            card.append(image, details);

            imagePreview.appendChild(card);

        });

    });

    /*
    |--------------------------------------------------------------------------
    | Form Validation
    |--------------------------------------------------------------------------
    */

    form.addEventListener('submit', event => {

        if (!variantList.children.length) {

            event.preventDefault();

            alert('Add at least one product variant.');

            return;

        }

        const combinations = new Set();

        const skus = new Set();

        for (const card of variantList.children) {

            const size = card.querySelector(
                'input[name$="[size]"]'
            ).value.trim();

            const color = card.querySelector(
                'input[name$="[color]"]'
            ).value.trim();

            const sku = card.querySelector(
                'input[name$="[sku]"]'
            ).value.trim().toUpperCase();

            const key = `${size}|${color}`.toLowerCase();

            if (
                !size
                || !color
                || !sku
                || combinations.has(key)
                || skus.has(sku)
            ) {

                event.preventDefault();

                alert(
                    'Check for empty or duplicate variant details.'
                );

                card.scrollIntoView({
                    behavior: 'smooth',
                    block: 'center'
                });

                return;

            }

            combinations.add(key);

            skus.add(sku);

        }

        const validColors = new Set(

    getVariantColors().map(normalizeColor)

);

for (const select of form.querySelectorAll(
    'select[data-image-color]'
)) {

    const value = normalizeColor(select.value);

    if (
        value !== '__general__'
        && !validColors.has(value)
    ) {

        event.preventDefault();

        alert(
            'Please assign a valid colour to every product image.'
        );

        select.focus();

        return;

    }

}

        const price = Number(
            form.elements.price.value
        );

        const sale = form.elements.sale_price.value;

        if (sale && Number(sale) >= price) {

            event.preventDefault();

            alert(
                'Sale price must be lower than the regular price.'
            );

            form.elements.sale_price.focus();

        }

    });

    window.addEventListener('pagehide', event => {

        if (!event.persisted) {

            previewUrls.forEach(url => {

                URL.revokeObjectURL(url);

            });

        }

    });

});