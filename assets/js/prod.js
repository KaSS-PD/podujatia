/* KaSS podujatia — modul Produkcia (admin) */
/* global KSS_Prod, jQuery, wp */
jQuery( function ( $ ) {
    'use strict';

    // -----------------------------------------------------------------------
    // Checklist: toggle done via AJAX
    // -----------------------------------------------------------------------

    $( document ).on( 'change', '.kss-prod-task-toggle', function () {
        var $cb  = $( this ),
            done = $cb.is( ':checked' );

        $.post( KSS_Prod.ajax_url, {
            action:  'kss_prod_toggle_task',
            nonce:   KSS_Prod.nonce,
            task_id: $cb.data( 'task-id' ),
            done:    done ? 1 : 0
        } ).done( function ( res ) {
            if ( res && res.success ) {
                $cb.closest( 'tr' ).toggleClass( 'kss-prod-task--done', done );
            } else {
                $cb.prop( 'checked', ! done );
            }
        } ).fail( function () {
            $cb.prop( 'checked', ! done );
        } );
    } );

    // Checklist: edit existing task — reuse the add-task form.
    $( document ).on( 'click', '.kss-prod-task-edit', function () {
        var $btn = $( this );
        $( '#kss-prod-task-id' ).val( $btn.data( 'task-id' ) );
        $( '#kss-prod-task-title' ).val( $btn.data( 'title' ) ).focus();
        $( '#kss-prod-task-deadline' ).val( $btn.data( 'deadline' ) );
        $( '#kss-prod-task-assignee-wrap select' ).val( String( $btn.data( 'assignee' ) || 0 ) );
        $( '#kss-prod-task-submit' ).text( $( '#kss-prod-task-submit' ).data( 'save-label' ) || 'Uložiť úlohu' );
        $( '#kss-prod-task-cancel' ).show();
    } );

    $( '#kss-prod-task-cancel' ).on( 'click', function () {
        $( '#kss-prod-task-id' ).val( 0 );
        $( '#kss-prod-task-title' ).val( '' );
        $( '#kss-prod-task-deadline' ).val( '' );
        $( '#kss-prod-task-assignee-wrap select' ).val( '0' );
        $( '#kss-prod-task-submit' ).text( $( '#kss-prod-task-submit' ).data( 'add-label' ) || '+ Pridať úlohu' );
        $( this ).hide();
    } );

    // -----------------------------------------------------------------------
    // File slots: drag & drop + file input + media library
    // -----------------------------------------------------------------------

    function uploadFile( $zone, file ) {
        var data = new FormData();
        data.append( 'action', 'kss_prod_upload_version' );
        data.append( 'nonce', KSS_Prod.nonce );
        data.append( 'asset_id', $zone.data( 'asset-id' ) );
        data.append( 'file', file );

        var $status = $zone.find( '.kss-prod-upload-status' );
        $status.show().text( KSS_Prod.i18n.uploading );

        $.ajax( {
            url:         KSS_Prod.ajax_url,
            method:      'POST',
            data:        data,
            processData: false,
            contentType: false
        } ).done( function ( res ) {
            if ( res && res.success ) {
                window.location.reload();
            } else {
                $status.text( ( res && res.data && res.data.message ) || KSS_Prod.i18n.upload_error );
            }
        } ).fail( function () {
            $status.text( KSS_Prod.i18n.upload_error );
        } );
    }

    $( document )
        .on( 'dragover dragenter', '.kss-prod-dropzone', function ( e ) {
            e.preventDefault();
            $( this ).addClass( 'kss-prod-dropzone--over' );
        } )
        .on( 'dragleave dragend', '.kss-prod-dropzone', function () {
            $( this ).removeClass( 'kss-prod-dropzone--over' );
        } )
        .on( 'drop', '.kss-prod-dropzone', function ( e ) {
            e.preventDefault();
            var $zone = $( this ).removeClass( 'kss-prod-dropzone--over' ),
                files = e.originalEvent.dataTransfer.files;
            if ( files && files.length ) {
                uploadFile( $zone, files[0] );
            }
        } );

    $( document ).on( 'click', '.kss-prod-pick-file', function () {
        $( this ).closest( '.kss-prod-dropzone' ).find( '.kss-prod-file-input' ).trigger( 'click' );
    } );

    $( document ).on( 'change', '.kss-prod-file-input', function () {
        if ( this.files && this.files.length ) {
            uploadFile( $( this ).closest( '.kss-prod-dropzone' ), this.files[0] );
        }
    } );

    // Media library picker → new version from an existing attachment.
    $( document ).on( 'click', '.kss-prod-pick-media', function () {
        var $zone = $( this ).closest( '.kss-prod-dropzone' );

        var frame = wp.media( {
            title:    KSS_Prod.i18n.choose_file,
            button:   { text: KSS_Prod.i18n.use_file },
            multiple: false
        } );

        frame.on( 'select', function () {
            var attachment = frame.state().get( 'selection' ).first().toJSON();
            $.post( KSS_Prod.ajax_url, {
                action:        'kss_prod_add_version',
                nonce:         KSS_Prod.nonce,
                asset_id:      $zone.data( 'asset-id' ),
                attachment_id: attachment.id
            } ).done( function ( res ) {
                if ( res && res.success ) {
                    window.location.reload();
                } else {
                    window.alert( ( res && res.data && res.data.message ) || KSS_Prod.i18n.upload_error );
                }
            } );
        } );

        frame.open();
    } );

    // -----------------------------------------------------------------------
    // Lightbox: fullscreen preview with wheel/pinch zoom and pan
    // -----------------------------------------------------------------------

    var $lb    = $( '#kss-prod-lightbox' ),
        $lbImg = $lb.find( 'img' ),
        lbImg  = $lbImg.get( 0 ),
        state  = { scale: 1, x: 0, y: 0, panning: false, lastX: 0, lastY: 0, pinchDist: 0 };

    function applyTransform() {
        lbImg.style.transform = 'translate(' + state.x + 'px,' + state.y + 'px) scale(' + state.scale + ')';
    }

    function openLightbox( src ) {
        $lbImg.attr( 'src', src );
        $lb.show();
        $( 'body' ).css( 'overflow', 'hidden' );

        $lbImg.off( 'load' ).on( 'load', function () {
            // Fit to screen, centered.
            var sw = window.innerWidth, sh = window.innerHeight,
                iw = lbImg.naturalWidth || sw, ih = lbImg.naturalHeight || sh;
            state.scale = Math.min( sw / iw, sh / ih, 1 );
            state.x = ( sw - iw * state.scale ) / 2;
            state.y = ( sh - ih * state.scale ) / 2;
            applyTransform();
        } );
    }

    function closeLightbox() {
        $lb.hide();
        $lbImg.attr( 'src', '' );
        $( 'body' ).css( 'overflow', '' );
    }

    function zoomAt( cx, cy, factor ) {
        var newScale = Math.min( 12, Math.max( 0.05, state.scale * factor ) );
        factor = newScale / state.scale;
        // Keep the point under the cursor fixed.
        state.x = cx - ( cx - state.x ) * factor;
        state.y = cy - ( cy - state.y ) * factor;
        state.scale = newScale;
        applyTransform();
    }

    $( document ).on( 'click', '.kss-prod-preview-img', function () {
        openLightbox( $( this ).data( 'full' ) || this.src );
    } );

    $( '#kss-prod-lightbox-close' ).on( 'click', closeLightbox );
    $( document ).on( 'keyup', function ( e ) {
        if ( e.key === 'Escape' && $lb.is( ':visible' ) ) closeLightbox();
    } );

    $lb.on( 'wheel', function ( e ) {
        e.preventDefault();
        zoomAt( e.originalEvent.clientX, e.originalEvent.clientY, e.originalEvent.deltaY < 0 ? 1.15 : 1 / 1.15 );
    } );

    $lb.on( 'mousedown', function ( e ) {
        if ( e.target.id === 'kss-prod-lightbox-close' ) return;
        e.preventDefault();
        state.panning = true;
        state.lastX = e.clientX;
        state.lastY = e.clientY;
        $lb.addClass( 'kss-prod-lightbox--panning' );
    } );

    $( document ).on( 'mousemove', function ( e ) {
        if ( ! state.panning ) return;
        state.x += e.clientX - state.lastX;
        state.y += e.clientY - state.lastY;
        state.lastX = e.clientX;
        state.lastY = e.clientY;
        applyTransform();
    } ).on( 'mouseup', function () {
        state.panning = false;
        $lb.removeClass( 'kss-prod-lightbox--panning' );
    } );

    // Touch: one finger pan, two finger pinch zoom.
    $lb.on( 'touchstart', function ( e ) {
        var t = e.originalEvent.touches;
        if ( t.length === 1 ) {
            state.panning = true;
            state.lastX = t[0].clientX;
            state.lastY = t[0].clientY;
        } else if ( t.length === 2 ) {
            state.panning = false;
            state.pinchDist = Math.hypot( t[0].clientX - t[1].clientX, t[0].clientY - t[1].clientY );
        }
    } );

    $lb.on( 'touchmove', function ( e ) {
        e.preventDefault();
        var t = e.originalEvent.touches;
        if ( t.length === 1 && state.panning ) {
            state.x += t[0].clientX - state.lastX;
            state.y += t[0].clientY - state.lastY;
            state.lastX = t[0].clientX;
            state.lastY = t[0].clientY;
            applyTransform();
        } else if ( t.length === 2 ) {
            var dist = Math.hypot( t[0].clientX - t[1].clientX, t[0].clientY - t[1].clientY ),
                cx   = ( t[0].clientX + t[1].clientX ) / 2,
                cy   = ( t[0].clientY + t[1].clientY ) / 2;
            if ( state.pinchDist > 0 ) {
                zoomAt( cx, cy, dist / state.pinchDist );
            }
            state.pinchDist = dist;
        }
    } );

    $lb.on( 'touchend touchcancel', function () {
        state.panning = false;
        state.pinchDist = 0;
    } );

    // -----------------------------------------------------------------------
    // Settings: add/remove template rows
    // -----------------------------------------------------------------------

    function cloneTemplateRow( tableSelector ) {
        var $tbody = $( tableSelector + ' tbody' ),
            $row   = $tbody.find( 'tr' ).last().clone();
        $row.find( 'input[type=text]' ).val( '' );
        $row.find( 'input[type=number]' ).val( 0 );
        $row.find( 'select' ).prop( 'selectedIndex', 0 );
        $tbody.append( $row );
    }

    $( '#kss-prod-add-step' ).on( 'click', function () { cloneTemplateRow( '#kss-prod-steps' ); } );
    $( '#kss-prod-add-slot-row' ).on( 'click', function () { cloneTemplateRow( '#kss-prod-slots' ); } );

    $( document ).on( 'click', '.kss-prod-row-remove', function () {
        var $tbody = $( this ).closest( 'tbody' );
        if ( $tbody.find( 'tr' ).length > 1 ) {
            $( this ).closest( 'tr' ).remove();
        } else {
            // Keep one row as the clone template — just clear it.
            var $row = $( this ).closest( 'tr' );
            $row.find( 'input[type=text]' ).val( '' );
            $row.find( 'input[type=number]' ).val( 0 );
            $row.find( 'select' ).prop( 'selectedIndex', 0 );
        }
    } );
} );
