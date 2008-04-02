$(document).ready(function () {
    $('form.confirm-cull').submit(function () {
        return window.confirm('Mark this animal as culled?');
    });
});
