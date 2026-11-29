if (wps_js.isset(wps_js.global, 'request_params', 'page') && wps_js.global.request_params.page === "referrals") {
    function renderChart(chartId, searchData) {
        const chartElement = document.getElementById(chartId);
        if (chartElement) {
            const parentElement = jQuery(`#${chartId}`).parent();
            if (!searchData?.data?.datasets || searchData.data.datasets.length === 0) {
                parentElement.html(wps_js.no_results());
            } else {
                jQuery('.wps-postbox-chart--data').removeClass('c-chart__wps-skeleton--legend');
                parentElement.removeClass('c-chart__wps-skeleton');
                wps_js.new_line_chart(searchData, chartId);
            }
        }
    }

    // Overview > Top sites: All / Search / Social switch, no reload (the three lists are on the page)
    document.querySelectorAll('.wps-top-sites').forEach(function (card) {
        const footerLink = card.querySelector('.wps-card-footer__link');
        const footerLabel = card.querySelector('.wps-card-footer__label');

        card.querySelectorAll('.wps-top-sites__switch [role="tab"]').forEach(function (tab) {
            tab.addEventListener('click', function () {
                card.querySelectorAll('.wps-top-sites__switch [role="tab"]').forEach(function (other) {
                    const isCurrent = other === tab;
                    other.classList.toggle('is-current', isCurrent);
                    other.setAttribute('aria-selected', isCurrent ? 'true' : 'false');
                    const panel = document.getElementById(other.getAttribute('aria-controls'));
                    if (panel) panel.hidden = !isCurrent;
                });

                if (footerLink && tab.dataset.href) footerLink.setAttribute('href', tab.dataset.href);
                if (footerLabel && tab.dataset.link) footerLabel.textContent = tab.dataset.link;
            });
        });
    });

    if (typeof Wp_Statistics_Referrals_Object !== 'undefined') {
        const sourceCategoriesData = Wp_Statistics_Referrals_Object.source_category_chart_data;
        renderChart('sourceCategoriesChart', sourceCategoriesData);

        const socialMedia = Wp_Statistics_Referrals_Object.social_media_chart_data;
        renderChart('socialMediaChart', socialMedia);

        const incomeVisitorData = Wp_Statistics_Referrals_Object.search_engine_chart_data;
        renderChart('incomeVisitorChart', incomeVisitorData);

        const visitorChart = Wp_Statistics_Referrals_Object.traffic_chart_data;
        renderChart('referralVisitorChart', visitorChart);
    }
}
