import * as THREE from 'three';

import { GLTFLoader } from
    'three/addons/loaders/GLTFLoader.js';

import { createShowroomDecor } from
    './showroomDecor.js';

export function createStore(container) {
    const mobile = window.matchMedia('(pointer: coarse)').matches;

    const CONFIG = {
        showroom: '/models/vtb-showroom.glb',
        logo: '/images/vtb-logo.png',
        storeWidth: 15,
        eyeHeight: 1.65,
        speed: mobile ? 2.3 : 3.1,
        sensitivity: mobile ? 0.0035 : 0.0025,
        shirtsPerRack: 3
    };

    const PRODUCTS = [
        {
            name: 'PINK',
            file: '/models/clothes/vtb-pink-tee-joined.glb'
        },
        {
            name: 'BLACK',
            file: '/models/clothes/vtb-black-tee.glb'
        },
        {
            name: 'WHITE',
            file: '/models/clothes/vtb-white-tee.glb'
        },
        {
            name: 'CREAM',
            file: '/models/clothes/vtb-cream-tee.glb'
        },
        {
            name: 'CHARCOAL',
            file: '/models/clothes/vtb-charcoal-tee.glb'
        }
    ];

    let alive = true;
    let loaded = false;
    let visible = true;
    let raf = null;
    let previousTime = performance.now();

    let yaw = 0;
    let pitch = 0;
    let dragging = false;
    let walkingToTarget = false;
    let dragX = 0;
    let dragY = 0;

    const keys = {};
    const joystick = { x: 0, y: 0 };
    const destination = new THREE.Vector3();

    // =========================================
    // SCENE AND RENDERER
    // =========================================

    const scene = new THREE.Scene();
    scene.background = new THREE.Color('#e9e5de');

    const camera = new THREE.PerspectiveCamera(
        mobile ? 75 : 70,
        1,
        0.05,
        150
    );

    camera.rotation.order = 'YXZ';

    const renderer = new THREE.WebGLRenderer({
        antialias: !mobile,
        powerPreference: 'high-performance'
    });

    renderer.setPixelRatio(
        Math.min(
            window.devicePixelRatio || 1,
            mobile ? 1.2 : 1.5
        )
    );

    renderer.outputColorSpace = THREE.SRGBColorSpace;
    renderer.toneMapping = THREE.ACESFilmicToneMapping;
    renderer.toneMappingExposure = 0.85;
    renderer.shadowMap.enabled = false;

    container.innerHTML = '';
    container.style.position = 'relative';
    container.style.overflow = 'hidden';

    const canvas = renderer.domElement;

    Object.assign(canvas.style, {
        display: 'block',
        width: '100%',
        height: '100%',
        touchAction: 'none'
    });

    canvas.tabIndex = 0;
    container.appendChild(canvas);

    // =========================================
    // LIGHTING — COMPLETELY UNCHANGED
    // =========================================

    scene.add(
        new THREE.HemisphereLight(
            '#fff6e9',
            '#a7a2a0',
            1.15
        )
    );

    const mainLight = new THREE.DirectionalLight(
        '#fff4e5',
        1.3
    );

    mainLight.position.set(5, 10, 7);
    scene.add(mainLight);

    const fillLight = new THREE.DirectionalLight(
        '#e8edff',
        0.35
    );

    fillLight.position.set(-6, 5, -5);
    scene.add(fillLight);

    // =========================================
    // MATERIALS AND HELPERS
    // =========================================

    const black = new THREE.MeshStandardMaterial({
        color: '#171719',
        roughness: 0.45,
        metalness: 0.15
    });

 const silver = new THREE.MeshStandardMaterial({
    color: '#b49a6b',
    roughness: 0.32,
    metalness: 0.7
});

    const loader = new GLTFLoader();
    const raycaster = new THREE.Raycaster();
    const pointer = new THREE.Vector2();

    const architecture = [];
    const racks = [];

    let storeSize = new THREE.Vector3();

    let limits = {
        minX: -5,
        maxX: 5,
        minZ: -5,
        maxZ: 5
    };

    function box(w, h, d, material, parent = scene) {
        const mesh = new THREE.Mesh(
            new THREE.BoxGeometry(w, h, d),
            material
        );

        parent.add(mesh);
        return mesh;
    }

    function cylinder(radius, height, material, parent = scene) {
        const mesh = new THREE.Mesh(
            new THREE.CylinderGeometry(
                radius,
                radius,
                height,
                12
            ),
            material
        );

        parent.add(mesh);
        return mesh;
    }

    function withinBounds(x, z) {
        return (
            x >= limits.minX &&
            x <= limits.maxX &&
            z >= limits.minZ &&
            z <= limits.maxZ
        );
    }

    // =========================================
    // LOADING SCREEN
    // =========================================

    const loading = document.createElement('div');

    Object.assign(loading.style, {
        position: 'absolute',
        inset: '0',
        background: '#171717',
        color: '#fff',
        zIndex: '30',
        display: 'flex',
        alignItems: 'center',
        justifyContent: 'center',
        flexDirection: 'column',
        fontFamily: 'Arial, sans-serif',
        transition: 'opacity .5s',
        pointerEvents: 'none'
    });

    const loadingBrand = document.createElement('div');
    loadingBrand.textContent = 'VTB';

    Object.assign(loadingBrand.style, {
        fontFamily: 'Georgia, serif',
        fontSize: '48px',
        letterSpacing: '12px'
    });

    const loadingStatus = document.createElement('div');
    loadingStatus.textContent = 'ENTERING THE SHOWROOM';

    Object.assign(loadingStatus.style, {
        marginTop: '16px',
        fontSize: '10px',
        letterSpacing: '3px',
        opacity: '.7'
    });

    loading.append(loadingBrand, loadingStatus);
    container.appendChild(loading);

    function hideLoading() {
        loading.style.opacity = '0';

        setTimeout(() => {
            if (alive) loading.remove();
        }, 550);
    }

    // =========================================
    // ORIGINAL VTB BRANDING
    // =========================================

    function createBranding() {
        const backZ = limits.minZ + 0.75;

        const panel = box(3.8, 2.1, 0.09, black);
        panel.position.set(0, 2.6, backZ);

        const texture = new THREE.TextureLoader().load(
            CONFIG.logo,
            undefined,
            undefined,
            error => console.warn(
                'VTB logo unavailable:',
                error
            )
        );

        texture.colorSpace = THREE.SRGBColorSpace;

        const logo = new THREE.Mesh(
            new THREE.PlaneGeometry(3.35, 1.8),
            new THREE.MeshBasicMaterial({
                map: texture,
                side: THREE.DoubleSide,
                toneMapped: false
            })
        );

        logo.position.set(0, 2.6, backZ + 0.07);
        scene.add(logo);

        const counterZ = limits.minZ + 2.1;

        const counter = box(2.8, 1, 0.9, black);
        counter.position.set(0, 0.5, counterZ);

        const top = box(3, 0.08, 1, silver);
        top.position.set(0, 1.04, counterZ);
    }

    // =========================================
    // BOUTIQUE CLOTHING RACKS
    // =========================================

    function createClothingRack(x, z, rotation, width) {
        const group = new THREE.Group();

        group.position.set(x, 0, z);
        group.rotation.y = rotation;

        const base = box(
            width,
            0.065,
            0.48,
            black,
            group
        );

        base.position.y = 0.045;

        const leftX = -width / 2 + 0.12;
        const rightX = width / 2 - 0.12;

        [leftX, rightX].forEach(px => {
            const post = cylinder(
                0.025,
                2.1,
                silver,
                group
            );

            post.position.set(px, 1.1, 0);

            const foot = box(
                0.12,
                0.055,
                0.65,
                black,
                group
            );

            foot.position.set(px, 0.035, 0);
        });

        const bar = cylinder(
            0.028,
            width - 0.2,
            silver,
            group
        );

        bar.rotation.z = Math.PI / 2;
        bar.position.y = 2.15;

        scene.add(group);

        return group;
    }

    // Six racks: three on each side.
    // Positions are relative to the loaded showroom.
    // They can be tuned after viewing a screenshot.

  

function getRackLayout() {
    const depth = limits.maxZ - limits.minZ;
    const width = limits.maxX - limits.minX;

    const rackWidth = Math.min(
        2.4,
        depth * 0.16
    );

    const sideOffset = Math.min(
        2.5,
        width * 0.19
    );

    const zPositions = [
        limits.minZ + depth * 0.32,
        limits.minZ + depth * 0.50,
        limits.minZ + depth * 0.68
    ];

    const layout = [];

    zPositions.forEach((z, index) => {

        // Left displays.
        layout.push({
            x: -sideOffset,
            z,
            rotation: 0,
            width: rackWidth,
            startIndex: index
        });

        // Right displays.
        layout.push({
            x: sideOffset,
            z,
            rotation: 0,
            width: rackWidth,
            startIndex: index + 2
        });
    });

    return layout;
}


    // =========================================
    // LOAD AND REUSE REAL VTB SHIRT MODELS
    // =========================================

    function loadShirt(product) {
        return new Promise(resolve => {
            loader.load(
                product.file,
                gltf => resolve(gltf.scene),
                undefined,
                error => {
                    console.error(
                        `Could not load ${product.name}`,
                        error
                    );

                    resolve(null);
                }
            );
        });
    }

    function normalizeShirt(model) {
        if (!model) return null;

        // Wrap the source model so its internal
        // position and rotation remain intact.
        const wrapper = new THREE.Group();
        wrapper.add(model);

        wrapper.updateMatrixWorld(true);

        const initialBounds = new THREE.Box3()
            .setFromObject(wrapper);

        const initialSize = initialBounds.getSize(
            new THREE.Vector3()
        );

        if (initialSize.y < 0.001) return null;

       const scale = 0.85 / initialSize.y;

        model.scale.multiplyScalar(scale);

        wrapper.updateMatrixWorld(true);

        const bounds = new THREE.Box3()
            .setFromObject(wrapper);

        const center = bounds.getCenter(
            new THREE.Vector3()
        );

        model.position.sub(center);

        wrapper.updateMatrixWorld(true);

        return wrapper;
    }

    function isRackPositionSafe(info) {
        const half = info.width / 2 + 0.2;

        const dx = Math.abs(Math.cos(info.rotation)) * half +
            Math.abs(Math.sin(info.rotation)) * 0.45;

        const dz = Math.abs(Math.sin(info.rotation)) * half +
            Math.abs(Math.cos(info.rotation)) * 0.45;

        return (
            info.x - dx > limits.minX &&
            info.x + dx < limits.maxX &&
            info.z - dz > limits.minZ &&
            info.z + dz < limits.maxZ
        );
    }

    function addHangingShirts() {
        const layout = getRackLayout()
            .filter(isRackPositionSafe);

        // Create racks immediately so they are
        // visible while clothing models load.
        layout.forEach(info => {
            const rack = createClothingRack(
                info.x,
                info.z,
                info.rotation,
                info.width
            );

            racks.push({ group: rack, info });
        });

        Promise.all(
            PRODUCTS.map(loadShirt)
        ).then(models => {
            if (!alive) return;

            const sources = models.map(normalizeShirt);

            let totalShirts = 0;

            racks.forEach(({ group, info }, rackIndex) => {
                const count = CONFIG.shirtsPerRack;
                const usableWidth = info.width - 0.4;

                for (let i = 0; i < count; i++) {
                    const productIndex =
                        (i + info.startIndex) % PRODUCTS.length;

                    const source = sources[productIndex];

                    if (!source) continue;

                    const shirt = source.clone(true);

                    const x =
                        -usableWidth / 2 +
                        (usableWidth * i) / Math.max(1, count - 1);

                    // Shirts hang below the horizontal bar.
                    shirt.position.set(
                        x,
                        1.68,
                        0
                    );

                    // Side-on arrangement makes a dense
                    // clothing rack more natural.
                    shirt.rotation.y = 0;

                    group.add(shirt);
                    totalShirts++;
                }
            });

            console.info(
                `VTB: ${racks.length} racks, ${totalShirts} shirts loaded`
            );
        });
    }

    // =========================================
    // LOAD THE SHOWROOM
    // =========================================

    loader.load(
        CONFIG.showroom,

        gltf => {
            if (!alive) return;

            const store = gltf.scene;

            store.updateMatrixWorld(true);

            const original = new THREE.Box3()
                .setFromObject(store);

            const originalSize = original.getSize(
                new THREE.Vector3()
            );

            const scale =
                CONFIG.storeWidth /
                Math.max(originalSize.x, 0.001);

            store.scale.multiplyScalar(scale);
            store.updateMatrixWorld(true);

            const scaledBounds = new THREE.Box3()
                .setFromObject(store);

            const center = scaledBounds.getCenter(
                new THREE.Vector3()
            );

            store.position.x -= center.x;
            store.position.z -= center.z;
            store.position.y -= scaledBounds.min.y;

            store.updateMatrixWorld(true);
            scene.add(store);

            const storeBounds = new THREE.Box3()
                .setFromObject(store);

            storeSize = storeBounds.getSize(
                new THREE.Vector3()
            );

            limits = {
                minX: storeBounds.min.x + 0.65,
                maxX: storeBounds.max.x - 0.65,
                minZ: storeBounds.min.z + 0.65,
                maxZ: storeBounds.max.z - 0.65
            };

            store.traverse(object => {
                if (!object.isMesh) return;

                object.frustumCulled = true;
                object.castShadow = false;
                object.receiveShadow = false;

                architecture.push(object);
            });

            camera.position.set(
                0,
                CONFIG.eyeHeight,
                storeSize.z * 0.22
            );

            camera.rotation.set(0, 0, 0);
            yaw = 0;
            pitch = 0;

            destination.copy(camera.position);

           createBranding();

addHangingShirts();

createShowroomDecor(
    scene,
    limits,
    racks
);

loaded = true;

            loadingStatus.textContent =
                'WELCOME TO VICTORY THROUGH BELIEF';

            hideLoading();
            resume();
        },

        event => {
            if (event.total > 0) {
                loadingStatus.textContent =
                    `LOADING ${Math.round(
                        event.loaded / event.total * 100
                    )}%`;
            }
        },

        error => {
            console.error('Showroom load failed:', error);

            loadingStatus.textContent =
                'UNABLE TO LOAD THE SHOWROOM';
        }
    );

    // =========================================
    // CAMERA LOOK
    // =========================================

    function updateLook(dx, dy) {
        yaw -= dx * CONFIG.sensitivity;
        pitch -= dy * CONFIG.sensitivity;

        pitch = THREE.MathUtils.clamp(
            pitch,
            -Math.PI / 2.8,
            Math.PI / 2.8
        );

        camera.rotation.y = yaw;
        camera.rotation.x = pitch;
    }

    // =========================================
    // COLLISION DETECTION
    // =========================================

    function collision(fromX, fromZ, toX, toZ) {
        if (!withinBounds(toX, toZ)) return true;

        const direction = new THREE.Vector3(
            toX - fromX,
            0,
            toZ - fromZ
        );

        const distance = direction.length();

        if (distance < 0.0001) return false;

        direction.normalize();

        raycaster.set(
            new THREE.Vector3(fromX, 1.1, fromZ),
            direction
        );

        raycaster.near = 0;
        raycaster.far = distance + 0.28;

        const hits = raycaster.intersectObjects(
            architecture,
            false
        );

        const wallCollision = hits.some(hit => {
            if (!hit.face) return false;

            const normal = hit.face.normal.clone();

            const matrix = new THREE.Matrix3()
                .getNormalMatrix(hit.object.matrixWorld);

            normal.applyMatrix3(matrix).normalize();

            return Math.abs(normal.y) < 0.85;
        });

        if (wallCollision) return true;

        // Keep visitors from walking through
        // the newly created clothing racks.
        for (const { group, info } of racks) {
            const local = new THREE.Vector3(
                toX,
                0,
                toZ
            );

            group.worldToLocal(local);

            if (
                Math.abs(local.x) < info.width / 2 + 0.3 &&
                Math.abs(local.z) < 0.65
            ) {
                return true;
            }
        }

        return false;
    }

    // =========================================
    // WORKING LEFT-CLICK TO WALK
    // =========================================

    const ground = new THREE.Plane(
        new THREE.Vector3(0, 1, 0),
        0
    );

    const groundPoint = new THREE.Vector3();

    function walkTo(clientX, clientY) {
        if (!loaded) return;

        const rect = canvas.getBoundingClientRect();

        pointer.x =
            ((clientX - rect.left) / rect.width) * 2 - 1;

        pointer.y =
            -((clientY - rect.top) / rect.height) * 2 + 1;

        raycaster.setFromCamera(pointer, camera);

        const hit = raycaster.ray.intersectPlane(
            ground,
            groundPoint
        );

        if (!hit) return;

        if (!withinBounds(
            groundPoint.x,
            groundPoint.z
        )) return;

        destination.set(
            groundPoint.x,
            CONFIG.eyeHeight,
            groundPoint.z
        );

        walkingToTarget = true;
    }

    // =========================================
    // KEYBOARD MOVEMENT
    // =========================================

    const movementKeys = new Set([
        'w', 'a', 's', 'd',
        'arrowup', 'arrowdown',
        'arrowleft', 'arrowright'
    ]);

    function onKeyDown(event) {
        if (!loaded || document.hidden) return;

        const tag = document.activeElement?.tagName;

        if (
            ['INPUT', 'TEXTAREA', 'SELECT'].includes(tag)
        ) return;

        if (
            document.activeElement !== canvas &&
            !canvas.matches(':hover')
        ) return;

        const key = event.key.toLowerCase();

        if (!movementKeys.has(key)) return;

        keys[key] = true;
        event.preventDefault();
    }

    function onKeyUp(event) {
        keys[event.key.toLowerCase()] = false;
    }

    window.addEventListener('keydown', onKeyDown);
    window.addEventListener('keyup', onKeyUp);

    // =========================================
    // DESKTOP MOUSE
    // =========================================

    function onPointerDown(event) {
        canvas.focus({ preventScroll: true });

        if (mobile || event.button !== 2) return;

        dragging = true;
        dragX = event.clientX;
        dragY = event.clientY;

        canvas.setPointerCapture(event.pointerId);
    }

    function onPointerMove(event) {
        if (!dragging) return;

        updateLook(
            event.clientX - dragX,
            event.clientY - dragY
        );

        dragX = event.clientX;
        dragY = event.clientY;
    }

    function onPointerUp() {
        dragging = false;
    }

    function onClick(event) {
        if (!mobile && event.button === 0) {
            walkTo(event.clientX, event.clientY);
        }
    }

    function onContextMenu(event) {
        event.preventDefault();
    }

    canvas.addEventListener('pointerdown', onPointerDown);
    canvas.addEventListener('pointermove', onPointerMove);
    canvas.addEventListener('pointerup', onPointerUp);
    canvas.addEventListener('pointercancel', onPointerUp);
    canvas.addEventListener('click', onClick);
    canvas.addEventListener('contextmenu', onContextMenu);

    // =========================================
    // MOBILE CONTROLS
    // =========================================

    const controls = document.createElement('div');

    Object.assign(controls.style, {
        position: 'absolute',
        inset: '0',
        zIndex: '5',
        pointerEvents: 'none'
    });

    container.appendChild(controls);

    let joystickKnob = null;

    if (mobile) {
        const lookZone = document.createElement('div');

        Object.assign(lookZone.style, {
            position: 'absolute',
            right: '0',
            top: '0',
            width: '65%',
            height: '100%',
            pointerEvents: 'auto',
            touchAction: 'none'
        });

        controls.appendChild(lookZone);

        const joystickBase = document.createElement('div');

        Object.assign(joystickBase.style, {
            position: 'absolute',
            left: '22px',
            bottom: '30px',
            width: '110px',
            height: '110px',
            borderRadius: '50%',
            border: '1px solid rgba(255,255,255,.65)',
            background: 'rgba(0,0,0,.35)',
            pointerEvents: 'auto',
            touchAction: 'none'
        });

        joystickKnob = document.createElement('div');

        Object.assign(joystickKnob.style, {
            position: 'absolute',
            left: '50%',
            top: '50%',
            width: '42px',
            height: '42px',
            borderRadius: '50%',
            background: 'rgba(255,255,255,.85)',
            transform: 'translate(-50%, -50%)'
        });

        joystickBase.appendChild(joystickKnob);
        controls.appendChild(joystickBase);

        function updateJoystick(event) {
            const rect = joystickBase.getBoundingClientRect();

            let dx = (
                event.clientX - rect.left - rect.width / 2
            ) / 40;

            let dy = (
                event.clientY - rect.top - rect.height / 2
            ) / 40;

            const length = Math.hypot(dx, dy);

            if (length > 1) {
                dx /= length;
                dy /= length;
            }

            joystick.x = dx;
            joystick.y = dy;

            joystickKnob.style.transform =
                `translate(calc(-50% + ${dx * 34}px), ` +
                `calc(-50% + ${dy * 34}px))`;
        }

        function resetJoystick() {
            joystick.x = 0;
            joystick.y = 0;

            joystickKnob.style.transform =
                'translate(-50%, -50%)';
        }

        joystickBase.addEventListener(
            'pointerdown',
            event => {
                joystickBase.setPointerCapture(
                    event.pointerId
                );

                updateJoystick(event);
            }
        );

        joystickBase.addEventListener(
            'pointermove',
            event => {
                if (
                    joystickBase.hasPointerCapture(
                        event.pointerId
                    )
                ) {
                    updateJoystick(event);
                }
            }
        );

        joystickBase.addEventListener(
            'pointerup',
            resetJoystick
        );

        joystickBase.addEventListener(
            'pointercancel',
            resetJoystick
        );

        let lookId = null;
        let lastX = 0;
        let lastY = 0;
        let startX = 0;
        let startY = 0;
        let moved = false;

        lookZone.addEventListener(
            'pointerdown',
            event => {
                lookId = event.pointerId;

                lastX = startX = event.clientX;
                lastY = startY = event.clientY;

                moved = false;

                lookZone.setPointerCapture(
                    event.pointerId
                );
            }
        );

        lookZone.addEventListener(
            'pointermove',
            event => {
                if (event.pointerId !== lookId) return;

                const dx = event.clientX - lastX;
                const dy = event.clientY - lastY;

                if (
                    Math.abs(event.clientX - startX) > 8 ||
                    Math.abs(event.clientY - startY) > 8
                ) {
                    moved = true;
                }

                if (moved) updateLook(dx, dy);

                lastX = event.clientX;
                lastY = event.clientY;
            }
        );

        function endLook(event) {
            if (event.pointerId !== lookId) return;

            if (
                !moved &&
                event.type === 'pointerup'
            ) {
                walkTo(event.clientX, event.clientY);
            }

            lookId = null;
        }

        lookZone.addEventListener('pointerup', endLook);
        lookZone.addEventListener('pointercancel', endLook);
    } else {
        const hint = document.createElement('div');

        hint.textContent =
            'WASD / ARROW KEYS · CLICK FLOOR TO WALK · RIGHT DRAG TO LOOK';

        Object.assign(hint.style, {
            position: 'absolute',
            bottom: '15px',
            left: '50%',
            transform: 'translateX(-50%)',
            color: '#fff',
            background: 'rgba(0,0,0,.45)',
            padding: '10px 14px',
            fontSize: '10px',
            letterSpacing: '1px',
            whiteSpace: 'nowrap',
            pointerEvents: 'none'
        });

        controls.appendChild(hint);
    }

    // =========================================
    // ANIMATION LOOP
    // =========================================

    function animate(now) {
        raf = null;

        if (
            !alive ||
            !visible ||
            document.hidden
        ) return;

        const dt = Math.min(
            (now - previousTime) / 1000,
            0.05
        );

        previousTime = now;

        if (loaded) {
            let forward = 0;
            let sideways = 0;

            if (keys.w || keys.arrowup) forward++;
            if (keys.s || keys.arrowdown) forward--;

            if (keys.d || keys.arrowright) sideways++;
            if (keys.a || keys.arrowleft) sideways--;

            forward -= joystick.y;
            sideways += joystick.x;

            const length = Math.hypot(
                forward,
                sideways
            );

            if (length > 1) {
                forward /= length;
                sideways /= length;
            }

            if (length > 0.01) {
                walkingToTarget = false;

                const forwardX = -Math.sin(yaw);
                const forwardZ = -Math.cos(yaw);

                const rightX = Math.cos(yaw);
                const rightZ = -Math.sin(yaw);

                const nextX = camera.position.x + (
                    forwardX * forward +
                    rightX * sideways
                ) * CONFIG.speed * dt;

                const nextZ = camera.position.z + (
                    forwardZ * forward +
                    rightZ * sideways
                ) * CONFIG.speed * dt;

                if (!collision(
                    camera.position.x,
                    camera.position.z,
                    nextX,
                    camera.position.z
                )) {
                    camera.position.x = nextX;
                }

                if (!collision(
                    camera.position.x,
                    camera.position.z,
                    camera.position.x,
                    nextZ
                )) {
                    camera.position.z = nextZ;
                }
            }

            if (walkingToTarget) {
                const delta = destination.clone()
                    .sub(camera.position);

                delta.y = 0;

                const distance = delta.length();

                if (distance < 0.1) {
                    walkingToTarget = false;
                } else {
                    delta.normalize();

                    const step = Math.min(
                        distance,
                        CONFIG.speed * dt
                    );

                    const nextX =
                        camera.position.x + delta.x * step;

                    const nextZ =
                        camera.position.z + delta.z * step;

                    if (!collision(
                        camera.position.x,
                        camera.position.z,
                        nextX,
                        nextZ
                    )) {
                        camera.position.x = nextX;
                        camera.position.z = nextZ;
                    } else {
                        walkingToTarget = false;
                    }
                }
            }

            camera.position.y = CONFIG.eyeHeight;
        }

        renderer.render(scene, camera);
        raf = requestAnimationFrame(animate);
    }

    function pause() {
        if (raf !== null) {
            cancelAnimationFrame(raf);
            raf = null;
        }

        Object.keys(keys).forEach(key => {
            keys[key] = false;
        });

        joystick.x = 0;
        joystick.y = 0;

        if (joystickKnob) {
            joystickKnob.style.transform =
                'translate(-50%, -50%)';
        }
    }

    function resume() {
        if (
            !alive ||
            !loaded ||
            !visible ||
            document.hidden ||
            raf !== null
        ) return;

        previousTime = performance.now();
        raf = requestAnimationFrame(animate);
    }

    // =========================================
    // RESIZE AND VISIBILITY
    // =========================================

    function resize() {
        const width = container.clientWidth;
        const height = container.clientHeight;

        if (!width || !height) return;

        camera.aspect = width / height;
        camera.updateProjectionMatrix();

        renderer.setSize(width, height);
    }

    const resizeObserver = new ResizeObserver(resize);
    resizeObserver.observe(container);

    resize();

    const intersectionObserver = new IntersectionObserver(
        entries => {
            visible = entries[0].isIntersecting;

            if (visible) resume();
            else pause();
        },
        { threshold: 0 }
    );

    intersectionObserver.observe(container);

    function onVisibilityChange() {
        if (document.hidden) pause();
        else resume();
    }

    document.addEventListener(
        'visibilitychange',
        onVisibilityChange
    );

    // =========================================
    // CLEANUP
    // =========================================

    return function destroy() {
        alive = false;
        pause();

        intersectionObserver.disconnect();
        resizeObserver.disconnect();

        document.removeEventListener(
            'visibilitychange',
            onVisibilityChange
        );

        window.removeEventListener(
            'keydown',
            onKeyDown
        );

        window.removeEventListener(
            'keyup',
            onKeyUp
        );

        canvas.removeEventListener(
            'pointerdown',
            onPointerDown
        );

        canvas.removeEventListener(
            'pointermove',
            onPointerMove
        );

        canvas.removeEventListener(
            'pointerup',
            onPointerUp
        );

        canvas.removeEventListener(
            'pointercancel',
            onPointerUp
        );

        canvas.removeEventListener(
            'click',
            onClick
        );

        canvas.removeEventListener(
            'contextmenu',
            onContextMenu
        );

        const geometries = new Set();
        const materials = new Set();
        const textures = new Set();

        scene.traverse(object => {
            if (object.geometry) {
                geometries.add(object.geometry);
            }

            const mats = object.material
                ? (
                    Array.isArray(object.material)
                        ? object.material
                        : [object.material]
                )
                : [];

            mats.forEach(material => {
                materials.add(material);

                [
                    'map',
                    'normalMap',
                    'roughnessMap',
                    'metalnessMap',
                    'aoMap',
                    'emissiveMap'
                ].forEach(key => {
                    if (material[key]) {
                        textures.add(material[key]);
                    }
                });
            });
        });

        geometries.forEach(item => item.dispose());
        materials.forEach(item => item.dispose());
        textures.forEach(item => item.dispose());

        renderer.dispose();
        container.innerHTML = '';
    };
}
