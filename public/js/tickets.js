/**
 * The green stub: the arrows move between its messages. Every message lies in
 * the same spot, so nothing moves or changes size.
 */
(function () {
    'use strict';

    function initStub(stub) {
        var pager = stub.querySelector('[data-stub-pager]');
        if (!pager) {
            return;
        }
        var stacks = stub.querySelectorAll('.slip-stack');
        var count = pager.querySelector('[data-stub-count]');
        var total = stub.querySelectorAll('.slip-text').length;
        var at = 0;

        function show(index) {
            at = (index + total) % total;
            stacks.forEach(function (stack) {
                Array.prototype.forEach.call(stack.children, function (child, i) {
                    child.classList.toggle('is-on', i === at);
                });
            });
            count.textContent = (at + 1) + ' of ' + total;
            stub.classList.remove('is-fresh');
            void stub.offsetWidth;
            stub.classList.add('is-fresh');
        }

        pager.hidden = false;
        pager.querySelector('[data-stub-prev]').addEventListener('click', function () { show(at - 1); });
        pager.querySelector('[data-stub-next]').addEventListener('click', function () { show(at + 1); });
    }

    document.querySelectorAll('[data-stub]').forEach(initStub);
}());
