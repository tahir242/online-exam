/**
 * Imported first by the vision worker, before MediaPipe is evaluated.
 *
 * MediaPipe Tasks sends usage metrics to a Google endpoint (see its NOTICE file) and offers no
 * switch to turn that off. Inside this worker every request to another origin is refused, so the
 * only traffic is the WebAssembly runtime and the models, both served by this application.
 */
const origin = self.location.origin;
const isLocal = (url) => new URL(url, self.location.href).origin === origin;

const nativeFetch = self.fetch.bind(self);
self.fetch = (input, init) => {
    const url = typeof input === 'string' || input instanceof URL ? String(input) : input.url;

    return isLocal(url) ? nativeFetch(input, init) : Promise.reject(new TypeError('Off-origin request blocked'));
};

if (self.XMLHttpRequest) {
    const open = self.XMLHttpRequest.prototype.open;
    self.XMLHttpRequest.prototype.open = function (method, url, ...rest) {
        if (!isLocal(url)) throw new TypeError('Off-origin request blocked');

        return open.call(this, method, url, ...rest);
    };
}
