define([
    'uiComponent',
    'Magento_Checkout/js/model/payment/renderer-list'
], function (Component, rendererList) {
    'use strict';

    rendererList.push({
        type: 'synqt',
        component: 'Synqt_Payment/js/view/payment/method-renderer/synqt-method'
    });

    return Component.extend({});
});
