(function () {
    'use strict';

    if (BX.ApiShipCheckout) {
        return;
    }

    const pages = new Map();
    let lastResult = null;
    let widget = null;
    let scheduled = false;
    let map = null;
    let mapsReady = false;
    let mapsWaiting = false;
    const pointLimit = 99999;

    function destroyMap() {
        if (map) {
            map.destroy();
            map = null;
        }
    }

    function element(tag, text, className) {
        const node = document.createElement(tag);
        if (text) {
            node.textContent = text;
        }
        if (className) {
            node.className = className;
        }
        return node;
    }

    function schedule() {
        if (!scheduled) {
            scheduled = true;
            requestAnimationFrame(function () {
                scheduled = false;
                render();
            });
        }
    }

    function render() {
        if (window.ymaps && !mapsWaiting) {
            mapsWaiting = true;
            window.ymaps.ready(function () {
                mapsReady = true;
                lastResult = null;
                schedule();
            });
        }
        const checkout = BX.Sale && BX.Sale.OrderAjaxComponent;
        const form = document.getElementById('bx-soa-order-form');
        const result = checkout && checkout.result;
        const config = result && result.APISHIP_CHECKOUT;
        if (!form || !config) {
            destroyMap();
            if (widget) {
                widget.remove();
                widget = null;
            }
            lastResult = null;
            return;
        }
        if (lastResult === result && widget && widget.isConnected) {
            return;
        }
        lastResult = result;
        const propertyId = Number(config.propertyId) || 0;
        destroyMap();
        if (widget) {
            widget.remove();
        }
        widget = element('section', '', 'apiship-checkout');
        widget.id = 'apiship-checkout';
        const host = widget;
        const delivery = document.getElementById('bx-soa-delivery');
        if (delivery && form.contains(delivery)) {
            delivery.after(host);
        } else {
            form.append(host);
        }

        const input = element('input');
        input.type = 'hidden';
        input.name = 'ORDER_PROP_' + propertyId;
        input.value = config.selected ? config.selected.id : '';
        if (propertyId) {
            host.append(input);
        }
        host.hidden = !config.active;
        if (!config.active) {
            return;
        }

        host.append(element('h3', config.required ? 'Пункт выдачи ApiShip' : 'Пункт выдачи ApiShip (необязательно)'));
        const notice = element('div', config.error, 'apiship-checkout__error');
        notice.setAttribute('role', 'alert');
        host.append(notice);
        if (!propertyId || !config.filter.providerKey ||
            (!config.filter.city && !config.filter.cityGuid)) {
            return;
        }

        const key = JSON.stringify(config.filter);
        if (!pages.has(key)) {
            pages.set(key, {items: [], offset: 0, total: null, loading: false, error: ''});
        }
        const data = pages.get(key);
        const label = element('label', 'Выберите пункт выдачи');
        label.htmlFor = 'apiship-checkout-point';
        const select = element('select', '', 'apiship-checkout__select');
        select.id = label.htmlFor;
        const details = element('div', '', 'apiship-checkout__details');
        const status = element('div');
        status.setAttribute('role', 'status');
        const more = element('button', 'Повторить загрузку');
        more.type = 'button';
        const mapNode = element('div', '', 'apiship-checkout__map');
        mapNode.hidden = !mapsReady;
        select.hidden = mapsReady;
        label.hidden = mapsReady;
        const clear = element('button', 'Курьером / без пункта выдачи');
        clear.type = 'button';
        clear.hidden = !mapsReady || config.required;
        host.append(label, select, mapNode, clear, details, status, more);
        let mappedItems = null;

        function choose(id) {
            form.querySelectorAll('[name="' + input.name + '"]').forEach(function (node) {
                node.value = id;
            });
            input.value = id;
            checkout.sendRequest();
        }

        function coordinates(point) {
            return typeof point.lat === 'number' && typeof point.lng === 'number' &&
                Number.isFinite(point.lat) && Number.isFinite(point.lng) &&
                Math.abs(point.lat) <= 90 && Math.abs(point.lng) <= 180;
        }

        function paint() {
            if (!host.isConnected || widget !== host) {
                return;
            }
            const selected = input.value;
            const items = data.items.slice();
            if (config.selected && !items.some(point => String(point.id) === String(config.selected.id))) {
                items.unshift(config.selected);
            }
            if (!mapsReady) {
                select.replaceChildren(new Option(
                    config.required ? 'Выберите пункт выдачи' : 'Курьером / без пункта выдачи', ''
                ));
                items.forEach(function (point) {
                    select.add(new Option([point.address, point.name].filter(Boolean).join(' — '), String(point.id)));
                });
                select.value = selected;
                select.disabled = data.loading && !items.length;
            }
            const point = items.find(item => String(item.id) === selected);
            details.textContent = point ? ['Выбран пункт: ' + point.address, point.name, point.timetable]
                .filter(Boolean).join('\n') : (mapsReady ? 'Нажмите на метку, чтобы выбрать пункт выдачи.' : '');
            if (mapsReady && mappedItems !== data.items.length) {
                mappedItems = data.items.length;
                destroyMap();
                const points = items.filter(coordinates);
                if (points.length) {
                    map = new window.ymaps.Map(mapNode, {
                        center: [points[0].lat, points[0].lng],
                        zoom: 12,
                        controls: ['zoomControl', 'fullscreenControl']
                    });
                    map.behaviors.disable('scrollZoom');
                    const clusterer = new window.ymaps.Clusterer({
                        preset: 'islands#blueClusterIcons',
                        groupByCoordinates: false
                    });
                    clusterer.add(points.map(function (item) {
                        const marker = new window.ymaps.Placemark([item.lat, item.lng], {}, {
                            preset: String(item.id) === selected ? 'islands#redDotIcon' : 'islands#blueDotIcon'
                        });
                        marker.events.add('click', function () { choose(String(item.id)); });
                        return marker;
                    }));
                    map.geoObjects.add(clusterer);
                    if (points.length > 1) {
                        map.setBounds(clusterer.getBounds(), {checkZoomRange: true, zoomMargin: 30});
                    }
                }
                mapNode.hidden = !points.length;
            }
            status.textContent = data.error || (data.loading ? 'Загрузка пунктов выдачи…' :
                (items.length ? 'Загружено: ' + data.items.length + (data.total === null ? '' : ' из ' + data.total) :
                    'В выбранном городе нет доступных пунктов выдачи.'));
            more.disabled = data.loading;
            if (mapsReady) {
                const missing = items.filter(item => !coordinates(item)).length;
                if (missing) {
                    status.textContent += ' Без координат (не показаны на карте): ' + missing + '.';
                }
            }
            more.hidden = !data.error;
        }

        function load() {
            if (data.loading) {
                return;
            }
            data.loading = true;
            data.error = '';
            paint();
            BX.ajax.runAction('beeralex:apiship.api.PointsController.list', {
                method: 'GET',
                getParameters: {filter: config.filter, limit: pointLimit, offset: data.offset}
            }).then(function (response) {
                if (!response.data || !Array.isArray(response.data.items)) {
                    throw new Error('ApiShip вернул некорректный список пунктов.');
                }
                const batch = response.data.items;
                const known = new Set(data.items.map(point => String(point.id)));
                batch.forEach(function (point) {
                    if (!known.has(String(point.id))) {
                        data.items.push(point);
                        known.add(String(point.id));
                    }
                });
                data.offset += batch.length;
                const total = Number(response.data.total);
                data.total = total > 0 ? Math.max(total, data.offset) :
                    (batch.length < pointLimit ? data.offset : data.offset + 1);
                if (!batch.length && data.offset < data.total) {
                    throw new Error('ApiShip вернул неполный список пунктов. Повторите загрузку.');
                }
                data.loading = false;
                paint();
                if (data.offset < data.total) {
                    load();
                    return;
                }
                lastResult = null;
                schedule();
            }).catch(function (error) {
                data.loading = false;
                data.error = error.errors && error.errors.length ?
                    error.errors.map(item => item.message).join('; ') :
                    (error.message || 'Не удалось загрузить пункты выдачи. Повторите попытку.');
                paint();
                lastResult = null;
                schedule();
            });
        }

        select.addEventListener('change', function () {
            choose(select.value);
        });
        clear.addEventListener('click', function () { choose(''); });
        more.addEventListener('click', load);
        paint();
        if (data.total === null && !data.loading && !data.error) {
            load();
        }
    }

    BX.ApiShipCheckout = {refresh: schedule};
    BX.ready(function () {
        const form = document.getElementById('bx-soa-order-form');
        if (form) {
            new MutationObserver(schedule).observe(form, {childList: true, subtree: true});
            BX.addCustomEvent('onAjaxSuccess', schedule);
            schedule();
        }
    });
})();
