/**
 * Black-Box E2E QA Automation Suite — 7 Test Case (Equivalence Partitioning & Boundary Value Analysis)
 * Penanggung Jawab: Jovanka Surya Dilla (231011402318)
 * Target: Dealer Pro (AUTO COMPANY) — Laravel 11 Web Application
 * Tools: Cypress E2E (Headless Electron, 1366x900)
 */

const PACE = {
    typeFast: 0,
    typeFocus: 10,
    settle: 250,
    view: 550,
    focus: 750,
};

function futureDateISO(daysAhead = 2) {
    const target = new Date(Date.now() + daysAhead * 24 * 60 * 60 * 1000);
    const yyyy = target.getFullYear();
    const mm = String(target.getMonth() + 1).padStart(2, '0');
    const dd = String(target.getDate()).padStart(2, '0');
    return `${yyyy}-${mm}-${dd}`;
}

function stubExternalFonts() {
    cy.intercept('GET', 'https://fonts.bunny.net/**', {
        statusCode: 200,
        headers: { 'content-type': 'text/css' },
        body: '',
    });
}

function fillField(selector, value, delay = PACE.typeFast) {
    return cy.get(selector).clear().type(String(value), { delay });
}

function openShowroom() {
    stubExternalFonts();
    cy.visit('/');
    cy.get('#katalog-mobil').should('be.visible');
    cy.window().its('Alpine').should('exist');
    cy.wait(PACE.settle);
}

describe('Black-Box QA Suite — Dealer Pro (AUTO COMPANY)', () => {
    before(() => {
        cy.task('resetResults');
    });

    after(() => {
        cy.task('writeResults');
    });

    it('TC-BB-EP-01 [Positif] Equivalence Partitioning filter kategori katalog showroom dan verifikasi branding Dealer Pro / AUTO COMPANY', () => {
        openShowroom();

        cy.get('header').should(($header) => {
            const text = $header.text();
            expect(text).to.include('Dealer Pro');
            expect(text).to.include('AUTO COMPANY');
        });

        cy.document().its('documentElement.innerHTML').should('not.include', 'XYZ Motors');
        cy.document().its('documentElement.innerHTML').should('not.include', 'BMW M4');

        cy.get('#katalog-mobil').scrollIntoView();
        cy.wait(PACE.settle);

        cy.get('#katalog-mobil article:visible').then(($initialCards) => {
            const totalVisible = $initialCards.length;
            expect(totalVisible).to.be.at.least(4);

            cy.get('#katalog-mobil [role="tab"]').contains('EV (').click();
            cy.wait(PACE.view);

            cy.get('#katalog-mobil [role="tab"]')
                .contains('EV (')
                .should('have.attr', 'aria-selected', 'true');

            cy.get('#katalog-mobil article:visible').then(($evCards) => {
                const evVisible = $evCards.length;
                expect(evVisible).to.be.at.least(1);
                expect(evVisible).to.be.lessThan(totalVisible);
                expect($evCards.text()).to.include('Tesla Model 3');

                cy.get('#katalog-mobil').scrollIntoView({ offset: { top: -80, left: 0 } });
                cy.wait(PACE.settle);
                cy.screenshot('tc-bb-ep-01', { capture: 'viewport', overwrite: true });

                cy.get('#katalog-mobil [role="tab"]').contains('Semua (').click();
                cy.wait(PACE.view);

                cy.get('#katalog-mobil article:visible').should('have.length', totalVisible);

                cy.task('recordResult', {
                    id: 'TC-BB-EP-01',
                    method: 'Black-Box',
                    approach: 'Equivalence Partitioning (EP)',
                    type: 'Positif',
                    status: 'Passed',
                    actual_result: `Identitas Dealer Pro dan AUTO COMPANY tampil di navbar tanpa sisa teks XYZ Motors. Katalog menampilkan ${totalVisible} mobil pada tab Semua, tersaring menjadi ${evVisible} unit EV (Tesla Model 3, aria-selected=true), lalu kembali menampilkan ${totalVisible} unit saat tab Semua dipilih.`,
                    screenshot: 'tc-bb-ep-01.png',
                });
            });
        });
    });

    it('TC-BB-EP-02 [Positif] Equivalence Partitioning pengajuan Test Drive tamu, E-Ticket resmi, bukti cetak QR, PDF, localStorage, dan /find-tickets', () => {
        cy.clearLocalStorage();
        openShowroom();

        cy.intercept('POST', '/test-drive').as('submitTestDrive');

        cy.get('#tentang-kami button').contains('Jadwalkan Test Drive').scrollIntoView().click();
        cy.get('#test-drive-title').should('be.visible');
        cy.wait(PACE.settle);

        const preferredDate = `${futureDateISO(2)}T10:00`;
        fillField('#td_customer_name', 'Jovanka Surya Dilla');
        fillField('#td_customer_phone', '081234567890');
        cy.get('#td_select_car').select(1);
        fillField('#td_preferred_date', preferredDate);
        fillField('#td_license_id', '3171012345679999');
        fillField('#td_pickup_location', 'Showroom Pusat Dealer Pro');
        cy.wait(PACE.settle);

        cy.get('form[action*="/test-drive"] button[type="submit"]').contains('Kirim Pengajuan').click();

        cy.wait('@submitTestDrive').its('response.statusCode').should('eq', 200);

        cy.get('#ticket-proof-title').should('be.visible').and('contain.text', 'Reservasi Berhasil Tercatat');
        cy.wait(PACE.focus);
        cy.get('[x-text="createdTicketNumber"]')
            .should('be.visible')
            .invoke('text')
            .then((rawCode) => {
                const ticketCode = rawCode.trim();
                expect(ticketCode).to.match(/^TD-\d{8}-\d{4}$/);

                // Verifikasi penyimpanan otomatis di localStorage (dealerpro_saved_tickets)
                cy.window().then((win) => {
                    const saved = JSON.parse(win.localStorage.getItem('dealerpro_saved_tickets') || '[]');
                    expect(saved).to.be.an('array');
                    expect(saved.some((item) => item.ticket_number === ticketCode)).to.eq(true);
                });

                // Verifikasi endpoint PDF resmi (/tiket/{ticket}/pdf) beserta header privasi
                cy.request({
                    url: `/tiket/${ticketCode}/pdf`,
                    encoding: 'binary',
                }).then((pdfRes) => {
                    expect(pdfRes.status).to.eq(200);
                    expect(pdfRes.headers['content-type']).to.include('application/pdf');
                    expect(pdfRes.headers['cache-control']).to.include('no-store');
                    expect(pdfRes.headers['x-robots-tag']).to.include('noindex');
                    expect(pdfRes.body.slice(0, 4)).to.eq('%PDF');
                });

                // Verifikasi penolakan parameter tidak valid & fallback 081200000000 pada /find-tickets
                cy.request({
                    url: '/find-tickets?phone=123',
                    failOnStatusCode: false,
                }).then((badFindRes) => {
                    expect(badFindRes.status).to.eq(422);
                });
                cy.request('/find-tickets?phone=081200000000').then((fallbackRes) => {
                    expect(fallbackRes.status).to.eq(200);
                    expect(fallbackRes.body.found).to.eq(false);
                });

                // Verifikasi pemulihan tiket via /find-tickets berdasarkan nomor HP
                cy.request(`/find-tickets?phone=081234567890`).then((findRes) => {
                    expect(findRes.status).to.eq(200);
                    expect(findRes.body.found).to.eq(true);
                    expect(
                        findRes.body.tickets.some((t) => t.ticket_number === ticketCode),
                    ).to.eq(true);
                });

                // Verifikasi header privasi & halaman cetak E-Ticket resmi (/tiket/{ticket}/bukti)
                cy.request(`/tiket/${ticketCode}/bukti`).then((receiptHeadersRes) => {
                    expect(receiptHeadersRes.status).to.eq(200);
                    expect(receiptHeadersRes.headers['cache-control']).to.include('no-store');
                    expect(receiptHeadersRes.headers['x-robots-tag']).to.include('noindex');
                });

                stubExternalFonts();
                cy.visit(`/tiket/${ticketCode}/bukti`);
                cy.contains('Bukti Reservasi Resmi').should('be.visible');
                cy.contains(ticketCode).should('be.visible');

                // Verifikasi masking PII tamu (HP & nomor SIM disamarkan pada mode publik)
                cy.get('body')
                    .should('not.contain.text', '081234567890')
                    .and('not.contain.text', '3171012345679999')
                    .and('contain.text', '081*****7890')
                    .and('contain.text', '317*********9999');

                cy.get('img[src*="images/logo.jpg"]')
                    .should('be.visible')
                    .and(($img) => {
                        expect($img[0].naturalWidth).to.be.greaterThan(0);
                    });
                cy.get('svg[aria-label="QR Code Tiket"]')
                    .should('be.visible')
                    .find('path')
                    .should('have.length.at.least', 1);
                cy.get(`a[href*="/tiket/${ticketCode}/pdf"]`).should('be.visible');

                cy.wait(PACE.focus);
                cy.screenshot('tc-bb-ep-02', { capture: 'viewport', overwrite: true });

                cy.task('recordResult', {
                    id: 'TC-BB-EP-02',
                    method: 'Black-Box',
                    approach: 'Equivalence Partitioning (EP)',
                    type: 'Positif',
                    status: 'Passed',
                    actual_result: `Pengajuan Test Drive tamu menerbitkan modal E-Ticket Resmi ${ticketCode}, tersimpan di localStorage (dealerpro_saved_tickets), terpulihkan via /find-tickets (sementara phone=123 ditolak 422 dan 081200000000 tidak mengembalikan tiket), mengembalikan PDF valid (%PDF) dengan header no-store & noindex, serta halaman /tiket/${ticketCode}/bukti menampilkan logo, QR <svg>, dan PII ter-masking (081*****7890 & 317*********9999).`,
                    screenshot: 'tc-bb-ep-02.png',
                });
            });
    });

    it('TC-BB-EP-03 [Positif] Equivalence Partitioning pelacakan tiket publik #lacak-tiket dan halaman detail unit /cars/{slug}', () => {
        openShowroom();

        cy.intercept('GET', '/track-ticket*').as('trackTicket');

        cy.get('#lacak-tiket').scrollIntoView({ offset: { top: -80, left: 0 } });
        cy.wait(PACE.settle);
        fillField('#ticket_lookup_input', 'SRV-20261001-0001', PACE.typeFocus);
        cy.wait(250);
        cy.get('#lacak-tiket button[type="submit"]').contains('Cek Status Tiket').click();

        cy.wait('@trackTicket').its('response.statusCode').should('eq', 200);

        cy.get('#lacak-tiket [x-text="ticketResult?.ticket_number"]')
            .should('be.visible')
            .and('have.text', 'SRV-20261001-0001');

        cy.get('#lacak-tiket').should('contain.text', 'Ford Mustang GT (2024)');
        cy.get('#lacak-tiket').should('contain.text', 'B 1234 XYZ');

        cy.get('#lacak-tiket [x-text="ticketResult?.status_label"]')
            .invoke('text')
            .then((statusRaw) => {
                const statusText = statusRaw.trim();
                expect(statusText.toUpperCase()).to.eq('DIKERJAKAN');

                cy.get('#lacak-tiket [x-text="ticketResult.mechanic_name"]')
                    .invoke('text')
                    .then((mechRaw) => {
                        const mechanicName = mechRaw.trim();
                        expect(mechanicName).to.not.be.empty;

                        cy.get('#lacak-tiket [x-text="ticketResult.total_cost_formatted"]')
                            .invoke('text')
                            .then((costRaw) => {
                                const costText = costRaw.trim();
                                expect(costText).to.include('1.375.000');

                                cy.get('#lacak-tiket [x-show="ticketResult"]').scrollIntoView({
                                    offset: { top: -110, left: 0 },
                                });
                                cy.wait(PACE.focus);
                                cy.screenshot('tc-bb-ep-03', { capture: 'viewport', overwrite: true });

                                // Verifikasi halaman detail unit /cars/{slug}
                                stubExternalFonts();
                                cy.visit('/cars/ford-mustang-gt-2024');
                                cy.url().should('include', '/cars/ford-mustang-gt-2024');
                                cy.contains('Ford').should('be.visible');
                                cy.contains('Mustang GT').should('be.visible');
                                cy.contains('450 HP').should('be.visible');
                                cy.contains('Rp980.000.000').should('be.visible');
                                cy.wait(PACE.view);

                                cy.task('recordResult', {
                                    id: 'TC-BB-EP-03',
                                    method: 'Black-Box',
                                    approach: 'Equivalence Partitioning (EP)',
                                    type: 'Positif',
                                    status: 'Passed',
                                    actual_result: `Pelacakan #lacak-tiket menampilkan SRV-20261001-0001 (Ford Mustang GT 2024, B 1234 XYZ, status '${statusText.toUpperCase()}', mekanik ${mechanicName}, total biaya ${costText}), dan halaman detail /cars/ford-mustang-gt-2024 memuat spesifikasi (450 HP) serta harga OTR Rp980.000.000.`,
                                    screenshot: 'tc-bb-ep-03.png',
                                });
                            });
                    });
            });
    });

    it('TC-BB-EP-04 [Negatif] Equivalence Partitioning login portal staf /logind dengan kata sandi salah', () => {
        stubExternalFonts();
        cy.visit('/logind');

        cy.get('#email').should('be.visible');
        cy.contains('Dealer Pro').should('be.visible');
        cy.contains('AUTO COMPANY Portal').should('be.visible');

        fillField('#email', 'superadmin@xyzmotors.id');
        fillField('#password', 'PasswordSalah999', PACE.typeFocus);
        cy.wait(250);
        cy.get('button[type="submit"]').contains('Masuk Portal Staf').click();

        cy.url().should('match', /\/logind|\/login/);
        cy.contains(/tidak sesuai|do not match/i)
            .should('be.visible')
            .invoke('text')
            .then((errRaw) => {
                const errText = errRaw.trim();
                cy.wait(PACE.focus);
                cy.screenshot('tc-bb-ep-04', { capture: 'viewport', overwrite: true });

                cy.task('recordResult', {
                    id: 'TC-BB-EP-04',
                    method: 'Black-Box',
                    approach: 'Equivalence Partitioning (EP)',
                    type: 'Negatif',
                    status: 'Passed',
                    actual_result: `Identitas Dealer Pro dan AUTO COMPANY Portal tampil pada /logind. Kata sandi salah ditolak, URL tetap di halaman login, dan pesan error '${errText}' tampil.`,
                    screenshot: 'tc-bb-ep-04.png',
                });
            });
    });

    it('TC-BB-BVA-01 [Negatif] Boundary Value Analysis jam operasional booking servis 21:00 di luar 08:00-17:00 WIB dengan toast z-[60] di atas modal', () => {
        openShowroom();

        cy.intercept('POST', '/service-booking').as('submitServiceInvalidHour');

        cy.get('#tentang-kami button').contains('Booking Servis').scrollIntoView().click();
        cy.get('#service-booking-title').should('be.visible');
        cy.wait(PACE.settle);

        fillField('#srv_customer_name', 'Jovanka Surya Dilla');
        fillField('#srv_customer_phone', '081234567890');
        fillField('#srv_plate', 'B 9876 ABC');
        fillField('#srv_model', 'Ford Mustang GT');
        fillField('#srv_year', '2024');
        fillField('#srv_odometer', '15000');
        cy.get('#srv_type').select('regular');
        fillField('#srv_date', futureDateISO(2));
        fillField('#srv_complaint', 'Pengecekan bunyi mesin dan penggantian oli berkala.');

        // Uji nilai batas luar jam operasional (21:00 WIB > batas atas 17:00 WIB)
        cy.get('#srv_slot_hour')
            .then(($select) => {
                const outOfBoundsOption = document.createElement('option');
                outOfBoundsOption.value = '21';
                outOfBoundsOption.textContent = '21:00 WIB';
                $select[0].appendChild(outOfBoundsOption);
            })
            .select('21');

        cy.wait(PACE.settle);
        cy.get('form[action*="/service-booking"] button[type="submit"]').contains('Konfirmasi Booking').click();

        cy.wait('@submitServiceInvalidHour').its('response.statusCode').should('eq', 422);

        // Verifikasi toast container memakai z-[60] (z-index = 60 > modal z-50) dan pesan validasi tampil jelas
        cy.get('[role="status"][aria-live="polite"]')
            .should('have.class', 'z-[60]')
            .and(($container) => {
                const zIndex = Number(window.getComputedStyle($container[0]).zIndex);
                expect(zIndex).to.eq(60);
            });

        cy.get('[role="status"][aria-live="polite"]')
            .contains(/jam operasional|8:00 - 17:00 WIB|08:00 - 17:00 WIB/i)
            .should('be.visible')
            .invoke('text')
            .then((toastTextRaw) => {
                const toastText = toastTextRaw.trim();
                cy.get('#ticket-proof-title').should('not.be.visible');

                cy.wait(PACE.focus);
                cy.screenshot('tc-bb-bva-01', { capture: 'viewport', overwrite: true });

                cy.task('recordResult', {
                    id: 'TC-BB-BVA-01',
                    method: 'Black-Box',
                    approach: 'Boundary Value Analysis (BVA)',
                    type: 'Negatif',
                    status: 'Passed',
                    actual_result: `Booking jam 21:00 WIB ditolak HTTP 422 dengan pesan '${toastText}'. Container toast terverifikasi pada z-index 60 (z-[60]) sehingga tampil tajam di atas modal z-50 dan modal E-Ticket tidak muncul.`,
                    screenshot: 'tc-bb-bva-01.png',
                });
            });
    });

    it('TC-BB-BVA-02 [Negatif] Boundary Value Analysis panjang minimal complaint_notes (< 10 karakter) dan kode tiket tidak terdaftar', () => {
        openShowroom();

        cy.intercept('POST', '/service-booking').as('submitShortComplaint');
        cy.intercept('GET', '/track-ticket*').as('trackMissingTicket');

        // Bagian A: Batas bawah - 1 pada complaint_notes (9 karakter < minimal 10 karakter)
        cy.get('#tentang-kami button').contains('Booking Servis').scrollIntoView().click();
        cy.get('#service-booking-title').should('be.visible');
        cy.wait(PACE.settle);

        fillField('#srv_customer_name', 'Jovanka Surya Dilla');
        fillField('#srv_customer_phone', '081234567890');
        fillField('#srv_plate', 'B 5432 DEF');
        fillField('#srv_model', 'Toyota Alphard');
        fillField('#srv_year', '2024');
        fillField('#srv_odometer', '12000');
        cy.get('#srv_type').select('regular');
        fillField('#srv_date', futureDateISO(2));
        cy.get('#srv_slot_hour').select('10');
        fillField('#srv_complaint', 'Oli bocor', PACE.typeFocus); // 9 karakter (min - 1)

        // Verifikasi atribut batas bawah HTML5 minlength="10" (input 9 karakter = min - 1), lalu uji penolakan backend HTTP 422
        cy.get('#srv_complaint')
            .should('have.attr', 'minlength', '10')
            .then(($el) => {
                expect($el[0].value.length).to.eq(9);
            })
            .invoke('removeAttr', 'minlength');

        cy.wait(250);
        cy.get('form[action*="/service-booking"] button[type="submit"]').contains('Konfirmasi Booking').click();

        cy.wait('@submitShortComplaint').its('response.statusCode').should('eq', 422);
        cy.get('[role="status"][aria-live="polite"]')
            .contains('Catatan keluhan minimal 10 karakter.')
            .should('be.visible');
        cy.get('#ticket-proof-title').should('not.be.visible');
        cy.wait(PACE.view);

        // Tutup modal lalu uji pencarian tiket tidak terdaftar pada #lacak-tiket
        cy.get('[aria-labelledby="service-booking-title"] button[aria-label="Tutup modal"]').click();
        cy.get('#service-booking-title').should('not.be.visible');
        cy.wait(PACE.settle);

        cy.get('#lacak-tiket').scrollIntoView({ offset: { top: -110, left: 0 } });
        fillField('#ticket_lookup_input', 'SRV-99991231-9999', PACE.typeFocus);
        cy.wait(250);
        cy.get('#lacak-tiket button[type="submit"]').contains('Cek Status Tiket').click();

        cy.wait('@trackMissingTicket').its('response.statusCode').should('eq', 404);

        cy.get('#lacak-tiket [x-text="ticketError"]')
            .should('be.visible')
            .and('contain.text', 'Nomor tiket tidak ditemukan.')
            .invoke('text')
            .then((notFoundTextRaw) => {
                const notFoundText = notFoundTextRaw.trim();
                cy.get('#lacak-tiket [x-text="ticketResult?.ticket_number"]').should('not.be.visible');

                cy.get('#lacak-tiket').scrollIntoView({ offset: { top: -100, left: 0 } });
                cy.wait(PACE.focus);
                cy.screenshot('tc-bb-bva-02', { capture: 'viewport', overwrite: true });

                cy.task('recordResult', {
                    id: 'TC-BB-BVA-02',
                    method: 'Black-Box',
                    approach: 'Boundary Value Analysis (BVA)',
                    type: 'Negatif',
                    status: 'Passed',
                    actual_result: `Input keluhan 9 karakter ('Oli bocor') ditolak validasi klien minlength=10 dan backend HTTP 422 ('Catatan keluhan minimal 10 karakter.'). Pencarian tiket fiktif SRV-99991231-9999 ditolak HTTP 404 dengan pesan '${notFoundText}'.`,
                    screenshot: 'tc-bb-bva-02.png',
                });
            });
    });

    it('TC-BB-EP-05 [Positif] Equivalence Partitioning katalog dan detail Porsche 911 Turbo S (992) serta halaman error kustom 404 Dealer Pro', () => {
        openShowroom();

        cy.get('#katalog-mobil').scrollIntoView();
        cy.get('#katalog-mobil article:visible')
            .contains('911 Turbo S (992)')
            .closest('article')
            .within(() => {
                cy.contains('Porsche').should('be.visible');
                cy.get('img')
                    .should('be.visible')
                    .and(($img) => {
                        expect($img[0].complete).to.eq(true);
                        expect($img[0].naturalWidth).to.be.greaterThan(0);
                    });
            });
        cy.wait(PACE.view);

        stubExternalFonts();
        cy.visit('/cars/porsche-911-turbo-s-992-2026');
        cy.url().should('include', '/cars/porsche-911-turbo-s-992-2026');
        cy.contains('Porsche').should('be.visible');
        cy.contains('911 Turbo S (992)').should('be.visible');
        cy.contains('650 HP').should('be.visible');
        cy.contains('Rp8.500.000.000').should('be.visible');
        cy.get('main section img')
            .first()
            .should('be.visible')
            .and(($img) => {
                expect($img[0].complete).to.eq(true);
                expect($img[0].naturalWidth).to.be.greaterThan(0);
            });
        cy.wait(PACE.focus);

        cy.request({
            url: '/halaman-tidak-ditemukan-404',
            failOnStatusCode: false,
        }).then((notFoundRes) => {
            expect(notFoundRes.status).to.eq(404);
            expect(notFoundRes.body).to.include('Halaman Tidak Ditemukan');
            expect(notFoundRes.body).to.include('Dealer Pro');
            expect(notFoundRes.body).to.not.include('Stack trace');
            expect(notFoundRes.body).to.not.include('Whoops');
            expect(notFoundRes.body).to.not.include('Symfony\\Component');
        });

        stubExternalFonts();
        cy.visit('/halaman-tidak-ditemukan-404', { failOnStatusCode: false });
        cy.contains('Error 404').should('be.visible');
        cy.contains('Halaman Tidak Ditemukan').should('be.visible');
        cy.contains('Kembali ke Showroom').should('be.visible');
        cy.get('img[src*="images/logo.jpg"]')
            .should('be.visible')
            .and(($img) => {
                expect($img[0].naturalWidth).to.be.greaterThan(0);
            });

        cy.wait(PACE.focus);
        cy.screenshot('tc-bb-ep-05', { capture: 'viewport', overwrite: true });

        cy.task('recordResult', {
            id: 'TC-BB-EP-05',
            method: 'Black-Box',
            approach: 'Equivalence Partitioning (EP)',
            type: 'Positif',
            status: 'Passed',
            actual_result: 'Unit Porsche 911 Turbo S (992) tampil di katalog dengan gambar valid (naturalWidth > 0), halaman detail /cars/porsche-911-turbo-s-992-2026 memuat 650 HP dan harga Rp8.500.000.000, serta rute /halaman-tidak-ditemukan-404 mengembalikan status 404 bermerek Dealer Pro berbahasa Indonesia tanpa stack trace.',
            screenshot: 'tc-bb-ep-05.png',
        });
    });
});
