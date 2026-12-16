// Keep only the Swiper options this block uses, with plain values; navigation and pagination use the block's own
// elements instead of selector strings from the markup.
const zoloSafeCarouselOptions = (carousel, raw) => {
    const isObject = (value) => value !== null && typeof value === 'object' && !Array.isArray(value);
    const isNumber = (value) => (typeof value === 'number' && Number.isFinite(value)) || (typeof value === 'string' && value.trim() !== '' && Number.isFinite(Number(value)));
    const pick = (source, numbers, booleans) => {
        const picked = {};
        if (isObject(source)) {
            Object.keys(source).forEach((key) => {
                if ((numbers.includes(key) && isNumber(source[key])) || (booleans.includes(key) && typeof source[key] === 'boolean')) {
                    picked[key] = source[key];
                }
            });
        }
        return picked;
    };
    const options = {};
    if (!isObject(raw)) {
        return options;
    }
    Object.keys(raw).forEach((key) => {
        const value = raw[key];
        switch (key) {
            case 'loop':
                if (typeof value === 'boolean') options.loop = value;
                break;
            case 'speed':
            case 'spaceBetween':
                if (isNumber(value)) options[key] = value;
                break;
            case 'slidesPerView':
                if (value === 'auto' || isNumber(value)) options.slidesPerView = value;
                break;
            case 'effect':
                if (['slide', 'fade', 'cube', 'coverflow', 'flip', 'creative', 'cards'].includes(value)) options.effect = value;
                break;
            case 'coverflowEffect':
                options.coverflowEffect = pick(value, ['rotate', 'stretch', 'depth', 'modifier', 'scale'], ['slideShadows']);
                break;
            case 'autoplay':
                options.autoplay = isObject(value)
                    ? pick(value, ['delay'], ['pauseOnMouseEnter', 'disableOnInteraction', 'reverseDirection', 'stopOnLastSlide'])
                    : value === true;
                break;
            case 'navigation': {
                const nextEl = carousel.querySelector('.swiper-zolo-next, .swiper-button-next');
                const prevEl = carousel.querySelector('.swiper-zolo-prev, .swiper-button-prev');
                options.navigation = value && nextEl && prevEl ? { nextEl, prevEl } : false;
                break;
            }
            case 'pagination': {
                const el = carousel.querySelector('.swiper-pagination');
                options.pagination = false;
                if (value && el) {
                    options.pagination = { el, ...pick(value, [], ['clickable', 'dynamicBullets']) };
                    if (['bullets', 'fraction', 'progressbar'].includes(value.type)) options.pagination.type = value.type;
                }
                break;
            }
            case 'breakpoints':
                options.breakpoints = {};
                if (isObject(value)) {
                    Object.keys(value).forEach((width) => {
                        if (/^@?[0-9]+(\.[0-9]+)?$/.test(width) && isObject(value[width])) {
                            const breakpoint = {};
                            Object.keys(value[width]).forEach((name) => {
                                const setting = value[width][name];
                                if ((name === 'slidesPerView' && (setting === 'auto' || isNumber(setting))) || (name === 'spaceBetween' && isNumber(setting))) {
                                    breakpoint[name] = setting;
                                }
                            });
                            options.breakpoints[width] = breakpoint;
                        }
                    });
                }
                break;
        }
    });
    return options;
};

window.addEventListener('DOMContentLoaded', () => {
    const zoloPostCarousel = document.querySelectorAll('.wp-block-zolo-post-carousel');
    if (zoloPostCarousel.length > 0) {
        zoloPostCarousel.forEach((carousel) => {
            const carouselSelector = carousel.querySelector('.swiper');
            const carouselOptions = carousel.dataset.settings;
            const carouselOptionsObj = zoloSafeCarouselOptions(carousel, JSON.parse(carouselOptions));
            new Swiper(carouselSelector, carouselOptionsObj);
        });
    }
});
