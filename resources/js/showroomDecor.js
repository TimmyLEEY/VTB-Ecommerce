
import * as THREE from 'three';

export function createShowroomDecor(scene, limits, racks) {

    const group = new THREE.Group();
    group.name = 'VTB Premium Interior';

    scene.add(group);

    const depth = limits.maxZ - limits.minZ;

    // =========================================
    // PREMIUM MATERIALS
    // =========================================

    const gold = new THREE.MeshStandardMaterial({
        color: '#b49a6b',
        metalness: 0.7,
        roughness: 0.32
    });

    const black = new THREE.MeshStandardMaterial({
        color: '#191919',
        metalness: 0.15,
        roughness: 0.45
    });

    const cream = new THREE.MeshStandardMaterial({
        color: '#e5ded0',
        roughness: 0.85
    });

    const wood = new THREE.MeshStandardMaterial({
        color: '#8c6544',
        roughness: 0.75
    });

    const soil = new THREE.MeshStandardMaterial({
        color: '#33291e',
        roughness: 1
    });

    const led = new THREE.MeshBasicMaterial({
        color: '#ffe3ac',
        toneMapped: false
    });

    const leafMaterials = [
        '#294b30',
        '#3b623e',
        '#52774a',
        '#24442e'
    ].map(color =>
        new THREE.MeshStandardMaterial({
            color,
            roughness: 0.8,
            side: THREE.DoubleSide
        })
    );

    function box(w, h, d, material, parent = group) {
        const mesh = new THREE.Mesh(
            new THREE.BoxGeometry(w, h, d),
            material
        );

        parent.add(mesh);

        return mesh;
    }

    function cylinder(
        top,
        bottom,
        height,
        material,
        parent = group
    ) {
        const mesh = new THREE.Mesh(
            new THREE.CylinderGeometry(
                top,
                bottom,
                height,
                16
            ),
            material
        );

        parent.add(mesh);

        return mesh;
    }

    // =========================================
    // CUSTOM VTB TYPOGRAPHY
    // =========================================

    function createTextTexture(
        lines,
        background = '#171719',
        foreground = '#e6d7ba'
    ) {
        const canvas = document.createElement('canvas');

        canvas.width = 1024;
        canvas.height = 512;

        const ctx = canvas.getContext('2d');

        ctx.fillStyle = background;
        ctx.fillRect(0, 0, 1024, 512);

        ctx.strokeStyle = '#a99165';
        ctx.lineWidth = 3;
        ctx.strokeRect(22, 22, 980, 468);

        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.fillStyle = foreground;

        lines.forEach(line => {
            ctx.font =
                `${line.weight || 'normal'} ` +
                `${line.size || 36}px ` +
                `${line.font || 'Arial'}`;

            ctx.fillText(
                line.text,
                512,
                line.y
            );
        });

        const texture = new THREE.CanvasTexture(canvas);

        texture.colorSpace = THREE.SRGBColorSpace;

        return texture;
    }

    function textPanel(
        lines,
        width,
        height,
        parent = group
    ) {
        const texture = createTextTexture(lines);

        const panel = new THREE.Mesh(
            new THREE.PlaneGeometry(width, height),
            new THREE.MeshBasicMaterial({
                map: texture,
                toneMapped: false
            })
        );

        parent.add(panel);

        return panel;
    }

    // =========================================
    // LUXURY RECEPTION COUNTER
    // =========================================

    function decorateReception() {
        const z = limits.minZ + 2.1;

        // Decorative wooden front.
        const front = box(
            2.72,
            0.86,
            0.035,
            wood
        );

        front.position.set(
            0,
            0.49,
            z + 0.468
        );

        // Vertical fluted wooden details.
        for (let i = 0; i < 24; i++) {
            const strip = box(
                0.065,
                0.86,
                0.045,
                black
            );

            strip.position.set(
                -1.29 + i * 0.112,
                0.49,
                z + 0.495
            );
        }

        // Champagne gold trim.
        const trim = box(
            2.8,
            0.035,
            0.045,
            gold
        );

        trim.position.set(
            0,
            0.94,
            z + 0.51
        );

        // Decorative illuminated base.
        const baseGlow = box(
            2.65,
            0.018,
            0.025,
            led
        );

        baseGlow.position.set(
            0,
            0.085,
            z + 0.51
        );

        // VTB reception badge.
        const badge = textPanel(
            [
                {
                    text: 'V T B',
                    size: 110,
                    y: 185,
                    font: 'Georgia'
                },
                {
                    text: 'VICTORY THROUGH BELIEF',
                    size: 30,
                    y: 330
                }
            ],
            1.15,
            0.48
        );

        badge.position.set(
            0,
            0.53,
            z + 0.53
        );

        // Decorative point-of-sale monitor.
        const monitor = new THREE.Group();

        monitor.position.set(
            0.75,
            1.08,
            z
        );

        group.add(monitor);

        const stand = cylinder(
            0.035,
            0.07,
            0.2,
            gold,
            monitor
        );

        stand.position.y = 0.1;

        const screen = box(
            0.48,
            0.31,
            0.045,
            black,
            monitor
        );

        screen.position.y = 0.32;

        const display = textPanel(
            [
                {
                    text: 'VTB',
                    size: 150,
                    y: 240,
                    font: 'Georgia'
                }
            ],
            0.43,
            0.26,
            monitor
        );

        display.position.set(
            0,
            0.32,
            0.025
        );

        // Small decorative accessory tray.
        const tray = box(
            0.48,
            0.035,
            0.27,
            gold
        );

        tray.position.set(
            -0.8,
            1.095,
            z
        );
    }

    // =========================================
    // REALISTIC DECORATIVE PLANTS
    // =========================================

    const leafGeometry = new THREE.SphereGeometry(
        1,
        8,
        6
    );

    function createPlant(x, z, height = 1.3) {
        const plant = new THREE.Group();

        plant.position.set(x, 0, z);
        group.add(plant);

        const pot = cylinder(
            0.22,
            0.16,
            0.38,
            cream,
            plant
        );

        pot.position.y = 0.19;

        const rim = cylinder(
            0.23,
            0.23,
            0.045,
            gold,
            plant
        );

        rim.position.y = 0.37;

        const dirt = cylinder(
            0.205,
            0.205,
            0.025,
            soil,
            plant
        );

        dirt.position.y = 0.405;

        const stem = cylinder(
            0.015,
            0.025,
            height - 0.35,
            wood,
            plant
        );

        stem.position.y =
            0.4 + (height - 0.35) / 2;

        const leafCount = 24;

        for (let i = 0; i < leafCount; i++) {
            const angle = i * 2.39996;
            const level = i / leafCount;

            const spread =
                0.13 + Math.sin(level * Math.PI) * 0.24;

            const leaf = new THREE.Mesh(
                leafGeometry,
                leafMaterials[i % leafMaterials.length]
            );

            leaf.scale.set(
                0.105,
                0.22,
                0.025
            );

            leaf.position.set(
                Math.cos(angle) * spread,
                0.62 + level * (height - 0.45),
                Math.sin(angle) * spread
            );

            leaf.rotation.set(
                Math.sin(angle) * 0.7,
                angle,
                Math.cos(angle) * 0.7
            );

            plant.add(leaf);
        }

        return plant;
    }

    // =========================================
    // PREMIUM CLOTHING RACK DETAILS
    // =========================================

    function decorateRacks() {
        const labels = [
            'THE SIGNATURE COLLECTION',
            'VICTORY SERIES',
            'EVERYDAY ESSENTIALS',
            'BUILT DIFFERENT',
            'THE VTB COLLECTION',
            'NEW ARRIVALS'
        ];

        racks.forEach(({ group: rack, info }, index) => {

            // Gold decorative strips along the base.
            const frontTrim = box(
                info.width - 0.1,
                0.025,
                0.025,
                gold,
                rack
            );

            frontTrim.position.set(
                0,
                0.065,
                0.25
            );

            const backTrim = frontTrim.clone();

            backTrim.position.z = -0.25;

            rack.add(backTrim);

            // Decorative rail illumination.
            const railGlow = box(
                info.width - 0.3,
                0.015,
                0.025,
                led,
                rack
            );

            railGlow.position.set(
                0,
                2.17,
                0
            );

            // Small collection sign.
            const sign = textPanel(
                [
                    {
                        text: 'V T B',
                        size: 95,
                        y: 155,
                        font: 'Georgia'
                    },
                    {
                        text: labels[index % labels.length],
                        size: 32,
                        y: 335
                    }
                ],
                Math.min(info.width - 0.15, 1.5),
                0.28,
                rack
            );

            sign.position.set(
                0,
                2.36,
                0.035
            );

            const signBack = box(
                Math.min(info.width - 0.15, 1.5),
                0.28,
                0.035,
                black,
                rack
            );

            signBack.position.set(
                0,
                2.36,
                0
            );
        });
    }

    // =========================================
    // VTB BRANDED FLOOR MAT
    // =========================================

    function createFloorMat() {
        const matZ = depth * 0.20;

        const mat = box(
            1.65,
            0.018,
            0.85,
            black
        );

        mat.position.set(
            0,
            0.025,
            matZ
        );

        const texture = createTextTexture([
            {
                text: 'V T B',
                size: 140,
                y: 185,
                font: 'Georgia'
            },
            {
                text: 'BUILT DIFFERENT',
                size: 35,
                y: 340
            }
        ]);

        const print = new THREE.Mesh(
            new THREE.PlaneGeometry(1.58, 0.78),
            new THREE.MeshBasicMaterial({
                map: texture,
                toneMapped: false
            })
        );

        print.rotation.x = -Math.PI / 2;

        print.position.set(
            0,
            0.036,
            matZ
        );

        group.add(print);
    }

    // =========================================
    // FEATURE WALL CAMPAIGN POSTERS
    // =========================================

    function createPoster(x, y, z, rotation, headline) {
        const poster = new THREE.Group();

        poster.position.set(x, y, z);
        poster.rotation.y = rotation;

        group.add(poster);

        const frame = box(
            0.95,
            1.35,
            0.045,
            gold,
            poster
        );

        const backing = box(
            0.91,
            1.31,
            0.048,
            black,
            poster
        );

        backing.position.z = 0.01;

        const canvas = document.createElement('canvas');

        canvas.width = 512;
        canvas.height = 768;

        const ctx = canvas.getContext('2d');

        ctx.fillStyle = '#171719';
        ctx.fillRect(0, 0, 512, 768);

        ctx.strokeStyle = '#a99165';
        ctx.lineWidth = 2;
        ctx.strokeRect(24, 24, 464, 720);

        ctx.textAlign = 'center';
        ctx.fillStyle = '#d8c5a4';

        ctx.font = '28px Arial';
        ctx.fillText('VICTORY THROUGH BELIEF', 256, 100);

        ctx.font = '150px Georgia';
        ctx.fillText('VB', 256, 345);

        ctx.font = 'bold 40px Arial';
        ctx.fillText(headline, 256, 480);

        ctx.font = '24px Arial';
        ctx.fillText('BELIEVE. BUILD. BECOME.', 256, 555);

        ctx.font = '18px Arial';
        ctx.fillText('THE VTB COLLECTION', 256, 680);

        const texture = new THREE.CanvasTexture(canvas);

        texture.colorSpace = THREE.SRGBColorSpace;

        const artwork = new THREE.Mesh(
            new THREE.PlaneGeometry(0.87, 1.27),
            new THREE.MeshBasicMaterial({
                map: texture,
                toneMapped: false
            })
        );

        artwork.position.z = 0.038;

        poster.add(artwork);

        return poster;
    }

    // =========================================
    // DECORATIVE MIRROR
    // =========================================

    function createMirror(x, z, rotation = 0) {
        const mirror = new THREE.Group();

        mirror.position.set(x, 0, z);
        mirror.rotation.y = rotation;

        group.add(mirror);

        const frame = box(
            0.78,
            1.95,
            0.055,
            gold,
            mirror
        );

        frame.position.y = 1.12;

        // Lightweight reflective-looking surface.
        // Not a real-time reflection.
        const canvas = document.createElement('canvas');

        canvas.width = 256;
        canvas.height = 512;

        const ctx = canvas.getContext('2d');

        const gradient = ctx.createLinearGradient(
            0, 0, 256, 512
        );

        gradient.addColorStop(0, '#aeb7ba');
        gradient.addColorStop(0.45, '#e2e6e7');
        gradient.addColorStop(0.6, '#bfc9ce');
        gradient.addColorStop(1, '#7c888f');

        ctx.fillStyle = gradient;
        ctx.fillRect(0, 0, 256, 512);

        const texture = new THREE.CanvasTexture(canvas);

        texture.colorSpace = THREE.SRGBColorSpace;

        const glass = new THREE.Mesh(
            new THREE.PlaneGeometry(0.72, 1.89),
            new THREE.MeshBasicMaterial({
                map: texture
            })
        );

        glass.position.set(
            0,
            1.12,
            0.03
        );

        mirror.add(glass);

        return mirror;
    }

    // =========================================
    // FEATURED COLLECTION PEDESTALS
    // =========================================

    function createPedestal(x, z, label) {
        const pedestal = new THREE.Group();

        pedestal.position.set(x, 0, z);

        group.add(pedestal);

        const base = box(
            0.65,
            0.65,
            0.65,
            cream,
            pedestal
        );

        base.position.y = 0.325;

        const top = box(
            0.69,
            0.045,
            0.69,
            gold,
            pedestal
        );

        top.position.y = 0.67;

        const sign = textPanel(
            [
                {
                    text: 'VTB',
                    size: 110,
                    y: 180,
                    font: 'Georgia'
                },
                {
                    text: label,
                    size: 38,
                    y: 340
                }
            ],
            0.5,
            0.25,
            pedestal
        );

        sign.position.set(
            0,
            0.32,
            0.33
        );

        return pedestal;
    }

    // =========================================
    // INTERIOR ARRANGEMENT
    // =========================================

    const backZ = limits.minZ + 2.1;

    decorateReception();
    decorateRacks();
    createFloorMat();

    // Plants near the reception.
    createPlant(-1.95, backZ, 1.35);
    createPlant(1.95, backZ, 1.35);

    // Optional decorations.
    // Enable after checking the initial placement.

    /*
    createPoster(
        -2.8,
        1.7,
        limits.minZ + 0.85,
        0,
        'BUILT DIFFERENT'
    );

    createPoster(
        2.8,
        1.7,
        limits.minZ + 0.85,
        0,
        'BELIEVE'
    );

    createMirror(
        -3.5,
        limits.minZ + depth * 0.45,
        Math.PI / 2
    );

    createPedestal(
        2.2,
        limits.minZ + depth * 0.85,
        'FEATURED'
    );
    */

    console.info('VTB: Premium showroom decor initialized');

    return group;
}
