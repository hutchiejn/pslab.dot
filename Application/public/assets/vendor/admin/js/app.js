(function($) {

    "use strict";

    // $.fn.scriptRepeater = function (opts) {
    //   var o = $.extend({
    //     addBtn: null,
    //     template: null,
    //     rowSelector: '.row',
    //     removeSelector: '.remove',
    //     minRows: 1,
    //     fields: [],                 // [{key:'name', selector:'input[...]'}, ...]
    //     errorEl: null,              // '#scriptPerformanceError'
    //     scrollOffset: 120,

    //     buildFromOld: null,         // function(old, addRow) {}
    //     validate: null,             // function($wrap, o) => {ok:boolean, message:string}
    //     cleanupRow: null,           // function($row, o) => true(remove) / false(keep)
    //     live: null,                 // function($wrap, clearError) {}

    //     required: true,
    //     requiredMessage: 'Please add at least one item before saving.',
    //     isRowEmpty: function ($row, o) {
    //       var empty = true;
    //       (o.fields || []).forEach(function (f) {
    //         var v = $.trim($row.find(f.selector).val() || '');
    //         if (v.length) empty = false;
    //       });
    //       return empty;
    //     },
    //   }, opts);

    //   var $wrap = this;
    //   var $form = $wrap.closest('form');

    //   function readOld() {
    //     var raw = $wrap.attr('data-old');
    //     if (!raw) return null;
    //     try { return JSON.parse(raw); } catch (e) { return null; }
    //   }

    //   function rowCount() {
    //     return $wrap.find(o.rowSelector).length;
    //   }

    //   function addRow(values) {
    //     values = values || {};
    //     var $node = $($(o.template)[0].content.cloneNode(true));

    //     o.fields.forEach(function (f) {
    //       if (values[f.key] !== undefined) {
    //         $node.find(f.selector).val(values[f.key]);
    //       }
    //     });

    //     $wrap.append($node);
    //   }

    //   function ensureMinRows() {
    //     while (rowCount() < o.minRows) addRow();
    //   }

    //   function showError(msg) {
    //     if (!o.errorEl) return;
    //     var $err = $(o.errorEl);
    //     $err.removeClass('d-none').text(msg);

    //     $('html, body').stop(true).animate({
    //       scrollTop: $err.offset().top - o.scrollOffset
    //     }, 400);
    //   }

    //   function clearError() {
    //     if (!o.errorEl) return;
    //     $(o.errorEl).addClass('d-none').text('');
    //   }

    //   // INIT (rebuild from old)
    //   $wrap.empty();
    //   var old = readOld();

    //   if (old && typeof o.buildFromOld === 'function') {
    //     o.buildFromOld(old, addRow);
    //   }

    //   ensureMinRows();

    //   // Add
    //   if (o.addBtn) {
    //     $(o.addBtn).on('click', function () {
    //       clearError();
    //       addRow();
    //       if (o.fields[0]) {
    //         $wrap.find(o.rowSelector + ':last ' + o.fields[0].selector).focus();
    //       }
    //     });
    //   }

    //   // Remove (delegated)
    //   $wrap.on('click', o.removeSelector, function () {
    //     if (rowCount() <= o.minRows) return;
    //     $(this).closest(o.rowSelector).remove();
    //   });

    //   // Live behavior
    //   if (typeof o.live === 'function') o.live($wrap, clearError);

    //   // Submit hooks
    //   if ($form.length) {
    //     $form.on('submit', function (e) {
    //       clearError();

    //       // Check if ALL rows are empty
    //       var allEmpty = true;
    //       $wrap.find(o.rowSelector).each(function () {
    //         if (!o.isRowEmpty($(this), o)) {
    //           allEmpty = false;
    //           return false; // break
    //         }
    //       });

    //       // nullable + all empty => remove empty rows then allow submit
    //       if (allEmpty && o.required === false) {
    //         $wrap.find(o.rowSelector).remove();
    //         return true;
    //       }

    //       // required + all empty => block submit
    //       if (allEmpty && o.required === true) {
    //         showError(o.requiredMessage);
    //         e.preventDefault();
    //         e.stopPropagation();
    //         return false;
    //       }

    //       // Validate only when something is filled
    //       if (typeof o.validate === 'function') {
    //         var res = o.validate($wrap, o);
    //         if (res && res.ok === false) {
    //           showError(res.message || 'Please fix the errors.');
    //           e.preventDefault();
    //           e.stopPropagation();
    //           return false;
    //         }
    //       }

    //       // Cleanup empty rows AFTER validation passes
    //       if (typeof o.cleanupRow === 'function') {
    //         $wrap.find(o.rowSelector).each(function () {
    //           var $row = $(this);
    //           if (o.cleanupRow($row, o) === true) $row.remove();
    //         });
    //       }

    //       return true;
    //     });
    //   }

    //   return this;
    // };


    $.fn.scriptRepeater = function (opts) {
      return this.each(function () {
        var $wrap = $(this);

        var o = $.extend({
          addBtn: null,
          template: null,
          rowSelector: '.row',
          removeSelector: '.remove',
          minRows: 1,
          fields: [],                 // [{key:'name', selector:'input[...]'}, ...]
          errorEl: null,              // '#someErrorBox'
          scrollOffset: 120,

          buildFromOld: null,         // function(old, addRow) {}
          validate: null,             // function($wrap, o) => {ok:boolean, message:string}
          cleanupRow: null,           // function($row, o) => true(remove) / false(keep)
          live: null,                 // function($wrap, clearError) {}

          required: true,
          requiredMessage: 'Please add at least one item before saving.',
          isRowEmpty: function ($row, o) {
            var empty = true;
            (o.fields || []).forEach(function (f) {
              var v = $.trim($row.find(f.selector).val() || '');
              if (v.length) empty = false;
            });
            return empty;
          },

          // ✅ NEW: AJAX prefill
          ajaxLoad: null, // { url, method, data, dataSrc, mapItem, onlyIfEmpty, errorMessage }

          // ✅ NEW: AJAX suggest (autocomplete)
          ajaxSuggest: [] // array of configs (see examples below)
        }, opts);

        var ns = '.scriptRepeater_' + ($wrap.attr('id') || Math.random().toString(36).slice(2));
        var $form = $wrap.closest('form');

        function readOld() {
          var raw = $wrap.attr('data-old');
          if (!raw) return null;
          try { return JSON.parse(raw); } catch (e) { return null; }
        }

        function rowCount() {
          return $wrap.find(o.rowSelector).length;
        }

        function addRow(values) {
          values = values || {};
          var $node = $($(o.template)[0].content.cloneNode(true));

          o.fields.forEach(function (f) {
            if (values[f.key] !== undefined) {
              $node.find(f.selector).val(values[f.key]);
            }
          });

          $wrap.append($node);
        }

        function ensureMinRows() {
          while (rowCount() < o.minRows) addRow();
        }

        function showError(msg) {
          if (!o.errorEl) return;
          var $err = $(o.errorEl);
          $err.removeClass('d-none').text(msg);

          $('html, body').stop(true).animate({
            scrollTop: $err.offset().top - o.scrollOffset
          }, 400);
        }

        function clearError() {
          if (!o.errorEl) return;
          $(o.errorEl).addClass('d-none').text('');
        }

        // ---------------------------
        // ✅ AJAX LOAD (prefill rows)
        // ---------------------------
        function runAjaxLoadIfNeeded() {
          if (!o.ajaxLoad || !o.ajaxLoad.url) return finalizeInit();

          var a = $.extend({
            method: 'GET',
            data: null, // object or function($wrap,o){...}
            onlyIfEmpty: true,
            errorMessage: null,
            dataSrc: function (resp) { return resp && resp.data ? resp.data : resp; }, // default
            mapItem: function (item) { return item; } // expects keys match o.fields keys
          }, o.ajaxLoad);

          if (a.onlyIfEmpty && rowCount() > 0) return finalizeInit();

          $.ajax({
            url: a.url,
            type: a.method,
            data: (typeof a.data === 'function') ? a.data($wrap, o) : a.data,
          }).done(function (resp) {
            var items = (typeof a.dataSrc === 'function') ? a.dataSrc(resp) : resp;
            if (!Array.isArray(items)) items = [];

            // rebuild rows from server
            $wrap.empty();
            items.forEach(function (item) {
              addRow((typeof a.mapItem === 'function') ? a.mapItem(item) : item);
            });

            finalizeInit();
          }).fail(function () {
            finalizeInit();
            if (a.errorMessage) showError(a.errorMessage);
          });
        }

        // ---------------------------
        // ✅ AJAX SUGGEST (autocomplete)
        // ---------------------------
        function initAjaxSuggest() {
          if (!o.ajaxSuggest || !o.ajaxSuggest.length) return;

          // close all menus on outside click (namespaced)
          $(document).off('click' + ns).on('click' + ns, function (e) {
            $wrap.find('[data-sr-menu]').removeClass('show');
          });

          o.ajaxSuggest.forEach(function (cfg) {
            var c = $.extend({
              selector: null,       // input selector inside row
              url: null,
              method: 'GET',
              queryParam: 'q',
              minChars: 2,
              delay: 250,
              limit: 10,
              data: null,           // function(q,$row,$input){...} or object
              dataSrc: function (resp) { return resp && resp.data ? resp.data : resp; },

              // display config
              display: null,        // function(item){ return '...' }
              displayFields: null,  // ['code','name']
              displaySeparator: ' — ',

              // value config
              value: null,          // function(item){ return '...' }
              valueField: null,     // 'name' / 'id' etc.

              // on pick
              onPick: null          // function(item,$row,$input){...}
            }, cfg);

            if (!c.selector || !c.url) return;

            function displayText(item) {
              if (typeof c.display === 'function') return c.display(item);
              if (Array.isArray(c.displayFields) && c.displayFields.length) {
                return c.displayFields.map(function (k) {
                  return (item && item[k] != null) ? String(item[k]) : '';
                }).filter(Boolean).join(c.displaySeparator);
              }
              return (item && (item.name || item.title || item.label || item.value)) ? String(item.name || item.title || item.label || item.value) : '';
            }

            function valueText(item) {
              if (typeof c.value === 'function') return c.value(item);
              if (c.valueField && item && item[c.valueField] != null) return String(item[c.valueField]);
              return displayText(item);
            }

            function getMenu($input) {
              var $menu = $input.data('srMenu');
              if ($menu && $menu.length) return $menu;

              var $parent = $input.closest('.position-relative');
              if (!$parent.length) $parent = $input.parent();

              $menu = $('<div class="dropdown-menu w-100"></div>')
                .attr('data-sr-menu', '1')
                .css({ position: 'absolute', top: '100%', left: 0, right: 0, zIndex: 1050 });

              $parent.append($menu);
              $input.data('srMenu', $menu);
              return $menu;
            }

            function hideMenu($input) {
              var $menu = $input.data('srMenu');
              if ($menu) $menu.removeClass('show');
            }

            function renderMenu($input, items) {
              var $menu = getMenu($input);
              $menu.empty();

              items = items || [];
              if (!items.length) {
                $menu.append('<span class="dropdown-item disabled">No results</span>');
                $menu.addClass('show');
                return;
              }

              items.slice(0, c.limit).forEach(function (item) {
                var $btn = $('<button type="button" class="dropdown-item"></button>');
                $btn.text(displayText(item));

                $btn.on('click', function (ev) {
                  ev.preventDefault();
                  ev.stopPropagation();

                  var $row = $input.closest(o.rowSelector);

                  if (typeof c.onPick === 'function') {
                    c.onPick(item, $row, $input);
                  } else {
                    $input.val(valueText(item));
                  }

                  hideMenu($input);
                });

                $menu.append($btn);
              });

              $menu.addClass('show');
            }

            function request(q, $input) {
              var $row = $input.closest(o.rowSelector);
              var payload = {};
              payload[c.queryParam] = q;

              var extra = (typeof c.data === 'function') ? c.data(q, $row, $input) : c.data;
              if (extra && typeof extra === 'object') payload = $.extend(payload, extra);

              $.ajax({
                url: c.url,
                type: c.method,
                data: payload
              }).done(function (resp) {
                var items = (typeof c.dataSrc === 'function') ? c.dataSrc(resp) : resp;
                if (!Array.isArray(items)) items = [];
                renderMenu($input, items);
              });
            }

            // delegated input handler (namespaced)
            $wrap.off('input' + ns, c.selector).on('input' + ns, c.selector, function (e) {
              clearError();

              var $input = $(this);
              var q = $.trim($input.val() || '');

              if (q.length < c.minChars) {
                hideMenu($input);
                return;
              }

              // debounce per input
              var t = $input.data('srTimer');
              if (t) clearTimeout(t);

              t = setTimeout(function () { request(q, $input); }, c.delay);
              $input.data('srTimer', t);

              // stop click bubbling so menu doesn't close instantly
              e.stopPropagation();
            });

            // keep menu open when clicking input
            $wrap.off('click' + ns, c.selector).on('click' + ns, c.selector, function (e) {
              e.stopPropagation();
            });
          });
        }

        function finalizeInit() {
          ensureMinRows();
          initAjaxSuggest();
        }

        // ---------------------------
        // INIT (rebuild from old)
        // ---------------------------
        $wrap.empty();
        var old = readOld();

        if (old && typeof o.buildFromOld === 'function') {
          o.buildFromOld(old, addRow);
        }

        // if old produced rows => finalize, else maybe ajaxLoad
        if (rowCount() > 0) {
          finalizeInit();
        } else {
          runAjaxLoadIfNeeded();
        }

        // Add
        if (o.addBtn) {
          $(o.addBtn).off('click' + ns).on('click' + ns, function () {
            clearError();
            addRow();
            if (o.fields[0]) {
              $wrap.find(o.rowSelector + ':last ' + o.fields[0].selector).focus();
            }
          });
        }

        // Remove (delegated)
        $wrap.off('click' + ns, o.removeSelector).on('click' + ns, o.removeSelector, function () {
          if (rowCount() <= o.minRows) return;
          $(this).closest(o.rowSelector).remove();
        });

        // Live behavior
        if (typeof o.live === 'function') o.live($wrap, clearError);

        // Submit hooks
        if ($form.length) {
          $form.off('submit' + ns).on('submit' + ns, function (e) {
            clearError();

            var allEmpty = true;
            $wrap.find(o.rowSelector).each(function () {
              if (!o.isRowEmpty($(this), o)) {
                allEmpty = false;
                return false;
              }
            });

            if (allEmpty && o.required === false) {
              $wrap.find(o.rowSelector).remove();
              return true;
            }

            if (allEmpty && o.required === true) {
              showError(o.requiredMessage);
              e.preventDefault();
              e.stopPropagation();
              return false;
            }

            if (typeof o.validate === 'function') {
              var res = o.validate($wrap, o);
              if (res && res.ok === false) {
                showError(res.message || 'Please fix the errors.');
                e.preventDefault();
                e.stopPropagation();
                return false;
              }
            }

            if (typeof o.cleanupRow === 'function') {
              $wrap.find(o.rowSelector).each(function () {
                var $row = $(this);
                if (o.cleanupRow($row, o) === true) $row.remove();
              });
            }

            return true;
          });
        }
      });
    };


    document.querySelectorAll('[data-year]').forEach((el) => {
        el.textContent = " " + new Date().getFullYear();
    });


    let inputNumeric = document.querySelectorAll('.input-numeric');
    if (inputNumeric) {
        inputNumeric.forEach((el) => {
            el.oninput = () => {
                el.value = el.value.replace(/[^0-9]/g, '').substr(0, 6);
            };
        });
    }

    let dropdown = document.querySelectorAll('[data-dropdown]'),
        dropdownv2 = document.querySelectorAll('[data-dropdown-v2]');

    if (dropdown !== null) {
        dropdown.forEach((el) => {
            let updateDropdownHeight = () => {
                let sideBarLinksMenu = el.querySelector('.vironeer-sidebar-link-menu');
                if (!sideBarLinksMenu) {
                    return;
                }

                if (el.classList.contains('active')) {
                    sideBarLinksMenu.style.height = sideBarLinksMenu.scrollHeight + 'px';
                } else {
                    sideBarLinksMenu.style.height = 0;
                }

                let parentDropdown = el.parentElement ? el.parentElement.closest('[data-dropdown]') : null;
                if (parentDropdown) {
                    let parentMenu = parentDropdown.querySelector('.vironeer-sidebar-link-menu');

                    if (parentMenu && parentDropdown.classList.contains('active')) {
                        parentMenu.style.height = parentMenu.scrollHeight + 'px';
                    }
                }
            };

            el.querySelector('.vironeer-sidebar-link-title').onclick = () => {
                el.classList.toggle('active');
                updateDropdownHeight();
            };
            window.addEventListener('load', updateDropdownHeight);
            window.addEventListener('resize', updateDropdownHeight);
        });
    }

    if (dropdownv2 !== null) {
        dropdownv2.forEach(function(el) {
            window.addEventListener('click', function(e) {
                if (el.contains(e.target)) {
                    el.classList.toggle('active');
                    setTimeout(function() {
                        el.classList.toggle('animated');
                    }, 0);
                } else {
                    el.classList.remove('active');
                    el.classList.remove('animated');
                }
            });
        });
    }

    let counterCards = document.querySelectorAll('.counter-card');
    let dashCountersOP = () => {
        counterCards.forEach((el) => {
            let itemWidth = 350,
                clientWidthX = el.clientWidth;
            if (clientWidthX > itemWidth) {
                el.classList.remove('active');
            } else {
                el.classList.add('active');
            }
        });
    };

    window.addEventListener('load', dashCountersOP);
    window.addEventListener('resize', dashCountersOP);

    let sideBar = document.querySelector('.vironeer-sidebar'),
        pageContent = document.querySelector('.vironeer-page-content'),
        sideBarIcon = document.querySelector('.vironeer-sibebar-icon');
    if (sideBar !== null) {
        sideBarIcon.onclick = () => {
            sideBar.classList.toggle('active');
            pageContent.classList.toggle('active');
            setTimeout(dashCountersOP, 150);

        };
        sideBar.querySelector('.overlay').onclick = () => {
            sideBar.classList.remove('active');
            pageContent.classList.remove('active');
        };
        window.addEventListener('resize', () => {
            if (window.innerWidth < 1200) {
                sideBar.classList.remove('active');
                pageContent.classList.remove('active');
            }
        });
    }

    let sidebarLinkCounter = document.querySelectorAll(".vironeer-sidebar-link-title .counter");
    if (sidebarLinkCounter) {
        sidebarLinkCounter.forEach((el) => {
            if (el.innerHTML == 0) {
                el.classList.add("disabled");
            }
        });
    }

    let navbarLinkCounter = document.querySelectorAll(".vironeer-notifications-title .counter");
    if (navbarLinkCounter) {
        navbarLinkCounter.forEach((el) => {
            if (el.innerHTML == 0) {
                el.classList.add("disabled");
            } else {
                el.classList.add("flashit");
            }
        });
    }

    let datatable = $('#datatable'),
        askDatatable = $('.ask-datatable'),
        datatable50 = $('.datatable50'),
        datatableConfig = {
            "language": {
                searchPlaceholder: "Start typing to search...",
                search: "",
                sLengthMenu: "Rows per page _MENU_",
                info: "Showing page _PAGE_ of _PAGES_",
            },
            "dom": '<"top"f><"table-wrapper"rt><"bottom"ilp><"clear">',
            drawCallback: function() {
                document.querySelector('.dataTables_wrapper .pagination').classList.add('pagination-sm');
                $('.dataTables_filter input').attr('type', 'text');
            }
        }
    if (datatable.length) {
        datatable.DataTable($.extend({}, datatableConfig, {
            order: [
                [0, "desc"]
            ],
        }));
    }

    if (askDatatable.length) {
        askDatatable.DataTable($.extend({}, datatableConfig, {
            "pageLength": 50,
        }));
    }

    if (datatable50.length) {
        datatable50.DataTable($.extend({}, datatableConfig, {
            "pageLength": 50,
            order: [
                [0, "desc"]
            ],
        }));
    }


    let ckeditor = document.querySelector('.ckeditor');
    if (ckeditor) {
        function UploadAdapterPlugin(editor) {
            editor.plugins.get('FileRepository').createUploadAdapter = (loader) => {
                return new UploadAdapter(loader);
            };
        }
        ClassicEditor.create(ckeditor, {
            extraPlugins: [UploadAdapterPlugin],
            mediaEmbed: {
                previewsInData: true,
            },
        }).catch(error => {
            alert(error);
        });
    }


    let selectFileBtn = $('#selectFileBtn'),
        selectedFileInput = $("#selectedFileInput"),
        filePreviewBox = $('.file-preview-box'),
        filePreviewImg = $('#filePreview');

    selectFileBtn.on('click', function() {
        selectedFileInput.trigger('click');
    });

    selectedFileInput.on('change', function() {
        var file = true,
            readLogoURL;
        if (file) {
            readLogoURL = function(input_file) {
                if (input_file.files && input_file.files[0]) {
                    var reader = new FileReader();
                    reader.onload = function(e) {
                        filePreviewBox.removeClass('d-none');
                        filePreviewImg.attr('src', e.target.result);
                    }
                    reader.readAsDataURL(input_file.files[0]);
                }
            }
        }
        readLogoURL(this);
    });

    $.ajaxSetup({
        headers: {
            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
        }
    });

    let createSlug = $("#create_slug"),
        showSlug = $('#show_slug');

    createSlug.on('change', function() {
        $.ajax({
            type: 'GET',
            url: GET_SLUG_URL,
            data: {
                content: $(this).val(),
            },
            success: function(data) {
                showSlug.val(data.slug);
            }
        });
    });

    let articleLang = $('#articleLang'),
        articleCategory = $('#articleCategory');

    articleLang.on('change', function() {
        const langCode = $(this).val();
        if (langCode) {
            $.ajax({
                url: BASE_URL + '/blog/articles/categories/' + langCode,
                type: "GET",
                dataType: "json",
                success: function(data) {
                    if ($.isEmptyObject(data.info)) {
                        articleCategory.empty();
                        $.each(data, function(key, value) {
                            articleCategory.append('<option value="' + key + '">' + value + '</option>');
                        });
                    } else {
                        articleCategory.empty();
                        articleCategory.append('<option value="" selected disabled>Choose</option>');
                        toastr.info(data.info);
                    }
                }
            });
        } else {
            articleCategory.empty();
        }
    });


    let ableToDeleteBtn = $('.vironeer-able-to-delete');
    ableToDeleteBtn.on('click', function(e) {
        e.preventDefault();
        Swal.fire({
            title: 'Are you sure?',
            text: "You won't be able to revert this!",
            icon: 'question',
            showCancelButton: true,
            allowOutsideClick: false,
            confirmButtonColor: PRIMARY_COLOR,
            confirmButtonText: 'Yes, delete it!',
        }).then((result) => {
            if (result.isConfirmed) {
                $(this).parents('form')[0].submit();
            }
        })
    });

    let confirmFormBtn = $('.vironeer-form-confirm');
    confirmFormBtn.on('click', function(e) {
        e.preventDefault();
        Swal.fire({
            title: 'Are you sure?',
            text: "Do you really want do this action?",
            icon: 'question',
            showCancelButton: true,
            allowOutsideClick: false,
            confirmButtonColor: PRIMARY_COLOR,
            confirmButtonText: 'Yes, Do it!',
        }).then((result) => {
            if (result.isConfirmed) {
                $(this).parents('form')[0].submit();
            }
        })
    });

    let confirmActionLink = $('.vironeer-link-confirm');
    confirmActionLink.on('click', function(e) {
        e.preventDefault();
        Swal.fire({
            title: 'Are you sure?',
            text: "Do you really want do this action?",
            icon: 'question',
            showCancelButton: true,
            allowOutsideClick: false,
            confirmButtonColor: PRIMARY_COLOR,
            confirmButtonText: 'Yes, Do it!',
        }).then((result) => {
            if (result.isConfirmed) {
                location.href = $(this).attr('href');
            }
        })
    });

    let SelectImagebButton = $('.vironeer-select-image-button');
    SelectImagebButton.on('click', function() {
        var dataId = $(this).data('id');
        let targetedImageInput = $('#vironeer-image-targeted-input-' + dataId),
            targetedImagePreview = $('#vironeer-preview-img-' + dataId);

        targetedImageInput.trigger('click');
        targetedImageInput.on('change', function() {
            var file = true,
                readLogoURL;
            if (file) {
                readLogoURL = function(input_file) {
                    if (input_file.files && input_file.files[0]) {
                        var reader = new FileReader();
                        reader.onload = function(e) {
                            targetedImagePreview.attr('src', e.target.result);
                        }
                        reader.readAsDataURL(input_file.files[0]);
                    }
                }
            }
            readLogoURL(this);
        });
    });


    let select2 = $(".select2");
    if (select2.length) {
        select2.select2({
            theme: "bootstrap-5",
            placeholder: "Choose",
        });
    }

    let select2Modal = $(".select2Modal"),
        addModal = $('#addModal');
    if (select2Modal.length) {
        select2Modal.select2({
            dropdownParent: addModal,
            theme: "bootstrap-5",
            placeholder: "Choose",
        });
    }

    window.removeSpaces = () => {
        let removeSpaces = $(".remove-spaces");
        removeSpaces.on('input', function() {
            $(this).val($(this).val().replace(/\s/g, ""));
        });
    }

    window.removeSpaces();

    if ($('#cssContent').length) {
        var element = document.getElementById("cssContent");
        var editor = CodeMirror.fromTextArea(element, {
            lineNumbers: true,
            mode: "text/css",
            theme: "monokai",
            keyMap: "sublime",
            autoCloseBrackets: true,
            matchBrackets: true,
            showCursorWhenSelecting: true,
        });
        editor.setSize(null, 700);
    }

    if ($('#jsContent').length) {
        var element = document.getElementById("jsContent");
        var editor = CodeMirror.fromTextArea(element, {
            lineNumbers: true,
            mode: "htmlmixed",
            theme: "monokai",
            keyMap: "sublime",
            autoCloseBrackets: true,
            matchBrackets: true,
            showCursorWhenSelecting: true,
        });
        editor.setSize(null, 400);
    }

    let logsBtn = $('.vironeer-getlog-btn'),
        logModal = $('#logModal');

    logsBtn.on('click', function(e) {
        e.preventDefault();
        const userID = $(this).data('user');
        const logID = $(this).data('log');
        $.ajax({
            url: BASE_URL + '/users/' + userID + '/edit/logs/get/' + logID,
            type: 'get',
            dataType: "JSON",
            success: function(response) {
                if ($.isEmptyObject(response.error)) {
                    $('#ip').attr('href', response.ip_link).html(response.ip);
                    $('#location').html(response.location);
                    $('#timezone').html(response.timezone);
                    $('#latitude').html(response.latitude);
                    $('#longitude').html(response.longitude);
                    $('#browser').html(response.browser);
                    $('#os').html(response.os);
                    logModal.modal('show');
                } else {
                    toastr.error(response.error);
                }
            },
        });
    });

    let changeUserAvatarInput = $('.vironeer-user-avatar'),
        changeUserAvatarForm = $('#changeUserAvatarForm'),
        changeUserAvatarError = $('.image-error-icon');

    changeUserAvatarInput.on('change', function(e) {
        e.preventDefault();
        const fileExtension = ['jpeg', 'jpg', 'png'];
        const userId = $(this).data('id');
        const formData = new FormData($(this).parents('form')[0]);
        if ($.inArray($(this).val().split('.').pop().toLowerCase(), fileExtension) == -1) {
            toastr.error('File type not allowed');
        } else {
            $.ajax({
                url: BASE_URL + '/users/' + userId + '/edit/change/avatar',
                type: 'POST',
                data: formData,
                contentType: false,
                cache: false,
                processData: false,
                success: function(response) {
                    if ($.isEmptyObject(response.error)) {
                        changeUserAvatarError.addClass('d-none');
                        changeUserAvatarForm.trigger("reset");
                        toastr.success(response.success);
                    } else {
                        changeUserAvatarError.removeClass('d-none');
                        changeUserAvatarForm.trigger("reset");
                        toastr.error(response.error);
                    }
                },
            });
        }
    });

    let input2Fa = $('#2faCheckbox');
    input2Fa.on('change', function() {
        if ($(this).is(':checked')) {
            Swal.fire({
                icon: "info",
                title: "Be careful",
                text: "If the user does not scan the QR code or have a code already it can't access to his account",
                confirmButtonColor: PRIMARY_COLOR,
                confirmButtonText: 'Ok, Get it',
            });
        }
    });

    let vironeerTargetMenu = $('.vironeer-sort-menu'),
        nestable = $('.nestable'),
        idsInput = $('#ids');

    if (vironeerTargetMenu.length) {
        vironeerTargetMenu.sortable({
            handle: '.vironeer-navigation-handle',
            placeholder: 'vironeer-navigation-placeholder',
            axis: "y",
            update: function() {
                const vironeerSortData = vironeerTargetMenu.sortable('toArray', {
                    attribute: 'data-id'
                })
                idsInput.attr('value', vironeerSortData.join(','));
            }
        });
    }

    if (nestable.length) {
        nestable.nestable({ maxDepth: 2 });
        nestable.on('change', function() {
            var data = JSON.stringify(nestable.nestable('serialize'));
            idsInput.attr('value', data);
        });
    }

    let commentView = $('.vironeer-view-comment'),
        viewCommentModal = $('#viewComment'),
        deleteCommentForm = $('#deleteCommentForm'),
        publishCommentForm = $('#publishCommentForm'),
        publishCommentBtn = $('.publish-comment-btn'),
        commentInput = $('#comment');
    commentView.on('click', function(e) {
        e.preventDefault();
        const id = $(this).data('id');
        $.ajax({
            url: BASE_URL + '/blog/comments/' + id + '/view',
            type: 'GET',
            dataType: 'JSON',
            success: function(response) {
                if ($.isEmptyObject(response.error)) {
                    commentInput.val(response.comment);
                    deleteCommentForm.attr('action', response.delete_link);
                    if (response.status === 1) {
                        publishCommentBtn.addClass('disabled');
                    } else {
                        publishCommentBtn.removeClass('disabled');
                        publishCommentForm.attr('action', response.publish_link);
                    }
                    viewCommentModal.modal('show');
                } else {
                    toastr.error(response.error);
                }
            },
        });
    });

    let inputPrice = $('.input-price');
    if (inputPrice.length) {
        inputPrice.priceFormat({
            prefix: '',
            thousandsSeparator: '',
            clearOnEmpty: true
        });
    }

    let freePlanCheckbox = $('.free-plan-checkbox'),
        planPriceInput = $('.plan-price input'),
        planPriceSpan = $('.plan-price span'),
        planRequireLogin = $('.plan-require-login'),
        planExpiration = $('.plan-expiration'),
        planExpirationInput = $('.plan-expiration-input input'),
        planExpirationSpan = $('.plan-expiration-input span');

    freePlanCheckbox.on('change', function() {
        if ($(this).prop('checked') == true) {
            planPriceInput.val('');
            planPriceInput.prop('disabled', true);
            planPriceSpan.addClass('disabled');
            planRequireLogin.removeClass('d-none');
        } else {
            planPriceInput.prop('disabled', false);
            planPriceSpan.removeClass('disabled');
            planRequireLogin.addClass('d-none');
        }
    });

    planExpiration.on('change', function() {
        if ($(this).prop('checked') == true) {
            planExpirationInput.val('');
            planExpirationInput.prop('disabled', true);
            planExpirationSpan.addClass('disabled');
        } else {
            planExpirationInput.prop('disabled', false);
            planExpirationSpan.removeClass('disabled');
        }
    });

    let customFeatures = $('#customFeatures'),
        addCustomFeature = $('#addCustomFeature'),
        customFeaturesCard = $('#customFeaturesCard');

    if (customFeatures.length) {
        addCustomFeature.on('click', function() {
            customFeatureI++;
            if (customFeatureI == 0) {
                customFeaturesCard.removeClass('d-none');
            }
            customFeatures.append('<li id="customFeature' + customFeatureI + '" class="list-group-item"> <div class="row g-2 align-items-center"> <div class="col"> <input type="text" name="custom_features[' + customFeatureI + '][name]" placeholder="Feature name" class="form-control" required> </div> <div class="col-auto"> <button type="button" data-id="' + customFeatureI + '" class="removeFeature btn btn-danger"><i class="fa fa-trash-alt"></i></button> </div> </div> </li>');
        });

        $(document).on('click', '.removeFeature', function() {
            const id = $(this).data('id');
            $('#customFeature' + id).remove();
            customFeatureI--;
            if (customFeatureI == -1) {
                customFeaturesCard.addClass('d-none');
            }
        });
    }

    let clipboardCopyBtn = document.querySelectorAll(".copy-btn");
    if (clipboardCopyBtn) {
        clipboardCopyBtn.forEach((el) => {
            let clipboardCopy = new ClipboardJS(clipboardCopyBtn);
            clipboardCopy.on('success', function(e) {
                toastr.success('Copied to clipboard');
            });
        });
    }

    let couponCodeInput = $('#couponCodeInput'),
        generateCouponBtn = $('#generateCouponBtn');
    if (couponCodeInput.length) {
        couponCodeInput.val(generateCoupon(12));

        function generateCoupon(length) {
            var result = '';
            var characters = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
            var charactersLength = characters.length;
            for (var i = 0; i < length; i++) {
                result += characters.charAt(Math.floor(Math.random() *
                    charactersLength));
            }
            return result;
        }
        couponCodeInput.on('input', function(e) {
            this.value = this.value.replace(/[^a-zA-Z0-9 _]/g, '').toUpperCase();
        });
        generateCouponBtn.on('click', function(e) {
            e.preventDefault();
            couponCodeInput.val(generateCoupon(12));
        });
    }

    let multipleSelectSearchForm = $('.multiple-select-search-form'),
        multipleSelectDeleteForm = $('.multiple-select-delete-form'),
        multipleSelectDeleteIds = $('.multiple-select-delete-ids'),
        multipleSelectCheckAll = $('.multiple-select-check-all'),
        multipleSelectCheckbox = $('.multiple-select-checkbox');
    if (multipleSelectCheckAll.length) {
        var multipleSelectDeleteIdsArr = [];
        multipleSelectCheckAll.on('click', function() {
            if ($(this).is(':checked', true)) {
                multipleSelectCheckbox.prop('checked', true);
                multipleSelectPushDeleteIds();
                multipleSelectSearchForm.addClass('d-none');
                multipleSelectDeleteForm.removeClass('d-none');
            } else {
                multipleSelectRemoveDeleteIds();
                multipleSelectCheckbox.prop('checked', false);
                multipleSelectSearchForm.removeClass('d-none');
                multipleSelectDeleteForm.addClass('d-none');
            }
        });
        multipleSelectCheckbox.on('click', function() {
            multipleSelectPushDeleteIds()
            if ($('.multiple-select-checkbox:checked').length == multipleSelectCheckbox.length) {
                multipleSelectCheckAll.prop('checked', true);
            } else {
                multipleSelectCheckAll.prop('checked', false);
            }
            if ($(this).is(':checked', true)) {
                multipleSelectSearchForm.addClass('d-none');
                multipleSelectDeleteForm.removeClass('d-none');
            } else {
                if ($('.multiple-select-checkbox:checked').length == 0) {
                    multipleSelectSearchForm.removeClass('d-none');
                    multipleSelectDeleteForm.addClass('d-none');
                }
            }
        });
        let multipleSelectPushDeleteIds = () => {
            multipleSelectDeleteIdsArr = [];
            $(".multiple-select-checkbox:checked").each(function() {
                multipleSelectDeleteIdsArr.push($(this).attr('data-id'));
            });
            multipleSelectDeleteIds.val(multipleSelectDeleteIdsArr);
        }
        let multipleSelectRemoveDeleteIds = () => {
            multipleSelectDeleteIdsArr = [];
            multipleSelectDeleteIds.val(multipleSelectDeleteIdsArr);
        }
    }

    let generateImageThumbnail = $('#generateImageThumbnail'), thumbnailOptions = $('#thumbnailOptions');

    generateImageThumbnail.on('change', function() {
        if ($(this).is(':checked')) {
            thumbnailOptions.removeClass('d-none');
        } else {
            thumbnailOptions.addClass('d-none');
        }
    });

    // // =========================

    // var $scriptFeatureWrap = $('#scriptFeaturesWrap');
    // var $scriptFeatureTpl  = $('#scriptFeatureRowTemplate');
    // var scriptFeatureMinRows = 1;

    // function rowScriptFeaturesCount() {
    //   return $scriptFeatureWrap.find('.feature-row').length;
    // }

    // function addScriptFeatureRow(value) {
    //   value = value || '';

    //   // clone <template> content into a jQuery element
    //   var $node = $($scriptFeatureTpl[0].content.cloneNode(true));
    //   $node.find('input[name="features[]"]').val(value);

    //   $scriptFeatureWrap.append($node);
    // }

    // // ✅ Build from old() input
    // var oldFeatures = [];
    // try { oldFeatures = JSON.parse($('#scriptFeaturesWrap').attr('data-old') || '[]'); } catch(e) {}
    // $scriptFeatureWrap.empty();

    // if (oldFeatures.length) {
    //     oldFeatures.forEach(function (v) { addScriptFeatureRow(v); });
    // } else {
    //     addScriptFeatureRow(); // 1 default
    // }

    // // 1 default row on load (avoid duplicates if server re-renders)
    // if (rowScriptFeaturesCount() < 1) {
    //   addScriptFeatureRow();
    // }

    // // Add feature
    // $('#addScriptCustomFeature').on('click', function () {
    //   addScriptFeatureRow();
    //   $scriptFeatureWrap.find('.feature-row:last input[name="features[]"]').trigger('focus');
    // });

    // // Remove feature (delegated)
    // $scriptFeatureWrap.on('click', '.feature-remove', function () {
    //   if (rowScriptFeaturesCount() <= scriptFeatureMinRows) return;
    //   $(this).closest('.feature-row').remove();
    // });

    // // Remove empty feature rows before submit (prevents nulls)
    // var $scriptFeatureForm = $scriptFeatureWrap.closest('form');

    // if ($scriptFeatureForm.length) {
    //   $scriptFeatureForm.on('submit', function () {

    //     $scriptFeatureWrap.find('.feature-row').each(function () {
    //       var $row = $(this);
    //       var feature = $.trim($row.find('.script-feature-name').val());

    //       // remove rows with no input
    //       if (!feature) {
    //         $row.remove();
    //       }
    //     });

    //     // Optional: ensure at least 1 row remains in UI after submit attempt
    //     // (NOT needed for saving, only for UX if submit fails server-side)
    //     // if (rowScriptFeaturesCount() < 1) addScriptFeatureRow();
    //   });
    // }


    // // =========================
    // var $scriptPerformanceWrap = $('#scriptPerformanceWrap');
    // var $scriptPerformanceTpl  = $('#scriptPerformanceRowTemplate');
    // var scriptPerformanceMinRows = 1;

    // function scriptPerformanceRowCount() {
    //     return $scriptPerformanceWrap.find('.script-performance-row').length;
    // }

    // function addScriptPerformanceRow(name, value) {
    //     name  = name  || '';
    //     value = value || '';

    //     var $node = $($scriptPerformanceTpl[0].content.cloneNode(true));
    //     $node.find('.script-performance-name').val(name);
    //     $node.find('.script-performance-value').val(value);

    //     $scriptPerformanceWrap.append($node);
    //     syncScriptPerformanceRequired($node.find('.script-performance-name')); // apply required state
    // }

    // function syncScriptPerformanceRequired($nameInput) {
    //     var $row = $nameInput.closest('.script-performance-row');
    //     var $valueInput = $row.find('.script-performance-value');

    //     var hasName = $.trim($nameInput.val()).length > 0;

    //     // If name has value -> value required
    //     $valueInput.prop('required', hasName);

    //     // If name cleared -> clear invalid state on value
    //     if (!hasName) {
    //       $valueInput.removeClass('is-invalid');
    //     }
    // }

    // function showScriptPerformanceError(msg) {
    //     var $el = $('#scriptPerformanceError');

    //     $el.removeClass('d-none').text(msg);

    //     // scroll to the error element
    //     $('html, body').stop(true).animate({
    //         scrollTop: $el.offset().top - 120 // adjust offset for fixed navbar
    //     }, 400);

    //     // optional: focus first input in the section
    //     setTimeout(function () {
    //         $('#scriptPerformanceWrap')
    //           .find('.script-performance-row:first .script-performance-name')
    //           .trigger('focus');
    //     }, 450);
    // }

    // function clearScriptPerformanceError() {
    //     $('#scriptPerformanceError').addClass('d-none').text('');
    // }

    // var scriptOldPerf = { names: [], values: [] };

    // try {
    //   scriptOldPerf = JSON.parse($('#scriptPerformanceWrap').attr('data-old') || '{}');
    // } catch (e) {
    //   scriptOldPerf = { names: [], values: [] };
    // }

    // var scriptPerfOldNames  = scriptOldPerf.names  || [];
    // var scriptPerfOldValues = scriptOldPerf.values || [];

    // $('#scriptPerformanceWrap').empty();

    // var len = Math.max(scriptPerfOldNames.length, scriptPerfOldValues.length);

    // if (len > 0) {
    //   for (var i = 0; i < len; i++) {
    //     addScriptPerformanceRow(scriptPerfOldNames[i] || '', scriptPerfOldValues[i] || '');
    //   }
    // } else {
    //   addScriptPerformanceRow(); // 1 default row
    // }

    // // 1 default row
    // if (scriptPerformanceRowCount() < 1) addScriptPerformanceRow();

    // // Add metric
    // $('#addScriptPerformanceMetric').on('click', function () {
    //     addScriptPerformanceRow();
    //     $scriptPerformanceWrap.find('.script-performance-row:last .script-performance-name').focus();
    // });

    // // Remove metric (keep at least 1)
    // $scriptPerformanceWrap.on('click', '.script-performance-remove', function () {
    //     if (scriptPerformanceRowCount() <= scriptPerformanceMinRows) return;
    //     $(this).closest('.script-performance-row').remove();
    // });

    // // Live toggle: when name changes, update required on value
    // $scriptPerformanceWrap.on('input', '.script-performance-name', function () {
    //     clearScriptPerformanceError();
    //     syncScriptPerformanceRequired($(this));
    // });

    // // Optional: if user types value, clear invalid styling
    // $scriptPerformanceWrap.on('input', '.script-performance-value', function () {
    //     clearScriptPerformanceError();
    //     $(this).removeClass('is-invalid');
    // });

    // // Block submit:
    // // - if all rows are empty (name+value empty everywhere)
    // // - if any row has name but missing value
    // var $form = $scriptPerformanceWrap.closest('form');

    // if ($form.length) {
    //     $form.on('submit', function (e) {
    //       clearScriptPerformanceError();

    //       var anyFilled = false;
    //       var hasError = false;

    //       $scriptPerformanceWrap.find('.script-performance-row').each(function () {
    //         var $row = $(this);
    //         var name = $.trim($row.find('.script-performance-name').val());
    //         var val  = $.trim($row.find('.script-performance-value').val());

    //         if (name.length || val.length) anyFilled = true;

    //         // rule: if name has value -> value required
    //         if (name.length && !val.length) {
    //           $row.find('.script-performance-value').addClass('is-invalid');
    //           hasError = true;
    //         }

    //         if (!name && !val) {
    //             $row.remove();
    //         }
    //       });

    //       // no save if empty all
    //       if (!anyFilled) {
    //         showScriptPerformanceError('Please add at least one Performance Summary metric before saving.');
    //         e.preventDefault();
    //         e.stopPropagation();
    //         return false;
    //       }

    //       // block if validation error
    //       if (hasError) {
    //         showScriptPerformanceError('Please fill in the Value for any metric that has a Name.');
    //         e.preventDefault();
    //         e.stopPropagation();
    //         return false;
    //       }

    //       // If you’re using Bootstrap validation styles elsewhere:
    //       // $(this).addClass('was-validated');
    //     });
    // }

    $('#scriptBestForWhoWrap').scriptRepeater({
      addBtn: '#addScriptBestForWho',
      template: '#scriptBestForWhoRowTemplate',
      rowSelector: '.best-for-who-row',
      removeSelector: '.best-for-who-remove',
      minRows: 1,

      required: true,
      errorEl: '#scriptBestForWhoError',

      fields: [{ key: 'who', selector: 'input[name="who_its_for[]"]' }],

      buildFromOld: function (old, addRow) {
        if (Array.isArray(old) && old.length) {
          old.forEach(function (v) {
            if ($.trim(v || '')) addRow({ who: v });
          });
        }
      },

      cleanupRow: function ($row) {
        var v = $.trim($row.find('input[name="who_its_for[]"]').val() || '');
        return !v;
      }
    });


    $('#scriptFeaturesWrap').scriptRepeater({
      addBtn: '#addScriptCustomFeature',
      template: '#scriptFeatureRowTemplate',
      rowSelector: '.feature-row',
      removeSelector: '.feature-remove',
      minRows: 1,

      required: true,
      errorEl: '#scriptFeaturesError',

      fields: [{ key: 'feature', selector: 'input[name="features[]"]' }],

      buildFromOld: function (old, addRow) {
        if (Array.isArray(old) && old.length) {
          old.forEach(function (v) {
            if ($.trim(v || '')) addRow({ feature: v });
          });
        }
      },

      cleanupRow: function ($row) {
        var v = $.trim($row.find('input[name="features[]"]').val() || '');
        return !v;
      }
    });


    $('#scriptPlanItemsWrap').scriptRepeater({
      addBtn: '#addScriptPlanItem',
      template: '#scriptPlanItemRowTemplate',
      rowSelector: '.plan-item-row',
      removeSelector: '.plan-item-remove',
      minRows: 1,

      required: true,
      errorEl: '#scriptPlanItemsError',
      requiredMessage: 'Please add at least one Plan Item before saving.',
      scrollOffset: 120,

      fields: [{ key: 'item', selector: 'input[name="plan-items[]"]' }],

      buildFromOld: function (old, addRow) {
        if (Array.isArray(old) && old.length) {
          old.forEach(function (v) {
            if ($.trim(v || '')) addRow({ item: v });
          });
        }
      },

      cleanupRow: function ($row) {
        var v = $.trim($row.find('input[name="plan-items[]"]').val() || '');
        return !v;
      },

      // ✅ Prefill rows from server if wrap is empty (no old data)
      // ajaxLoad: {
      //   url: '/admin/scripts/plan-items',        // <-- your endpoint (must return array)
      //   method: 'GET',
      //   onlyIfEmpty: true,                       // only load if there are no rows already
      //   errorMessage: 'Failed to load plan items.',
      //   dataSrc: function (resp) {
      //     // support: {data:[...]} or [...]
      //     return resp && resp.data ? resp.data : resp;
      //   },
      //   mapItem: function (item) {
      //     // map server keys -> plugin field keys
      //     // supports: {name:".."} OR {item:".."} OR {title:".."}
      //     return { item: item.item || item.name || item.title || '' };
      //   }
      // },

      // ✅ Autocomplete suggestions while typing
      ajaxSuggest: [{
        selector: 'input[name="plan-items[]"]',  // ✅ FIXED (was features[])
        url: '/admin/scripts/plan-items',         // endpoint should accept ?q=
        queryParam: 'q',
        minChars: 1,
        displayFields: ['name'],                 // dropdown label
        valueField: 'name'                       // value put into input when clicked
      }]
    });


    $('#scriptPerformanceWrap').scriptRepeater({
      addBtn: '#addScriptPerformanceMetric',
      template: '#scriptPerformanceRowTemplate',
      rowSelector: '.script-performance-row',
      removeSelector: '.script-performance-remove',
      minRows: 1,

      required: true, // ✅ nullable
      errorEl: '#scriptPerformanceError',

      fields: [
        { key: 'name',  selector: 'input[name="performance[name][]"]' },
        { key: 'value', selector: 'input[name="performance[value][]"]' }
      ],

      buildFromOld: function (old, addRow) {
        var names  = (old && old.names)  ? old.names  : [];
        var values = (old && old.values) ? old.values : [];
        var len = Math.max(names.length, values.length);

        for (var i = 0; i < len; i++) {
          var n = $.trim(names[i] || '');
          var v = $.trim(values[i] || '');
          if (n || v) addRow({ name: n, value: v });
        }
      },

      validate: function ($wrap) {
        var hasError = false;

        $wrap.find('.script-performance-row').each(function () {
          var $row = $(this);
          var n = $.trim($row.find('input[name="performance[name][]"]').val() || '');
          var v = $.trim($row.find('input[name="performance[value][]"]').val() || '');

          if (n && !v) {
            $row.find('input[name="performance[value][]"]').addClass('is-invalid');
            hasError = true;
          }
        });

        if (hasError) return { ok: false, message: null };
        return { ok: true };
      },

      cleanupRow: function ($row) {
        var n = $.trim($row.find('input[name="performance[name][]"]').val() || '');
        var v = $.trim($row.find('input[name="performance[value][]"]').val() || '');
        return (!n && !v);
      }
    });


    $('#scriptSettingWrap').scriptRepeater({
      addBtn: '#addScriptSetting',
      template: '#scriptSettingRowTemplate',
      rowSelector: '.script-setting-row',
      removeSelector: '.script-setting-remove',
      minRows: 1,

      required: false, // ✅ nullable
      errorEl: '#scriptSettingError',

      fields: [
        { key: 'name',  selector: 'input[name="setting[name][]"]' },
        { key: 'value', selector: 'input[name="setting[value][]"]' }
      ],

      buildFromOld: function (old, addRow) {
        var names  = (old && old.names)  ? old.names  : [];
        var values = (old && old.values) ? old.values : [];
        var len = Math.max(names.length, values.length);

        for (var i = 0; i < len; i++) {
          var n = $.trim(names[i] || '');
          var v = $.trim(values[i] || '');
          if (n || v) addRow({ name: n, value: v });
        }
      },

      validate: function ($wrap) {
        var hasError = false;

        $wrap.find('.script-setting-row').each(function () {
          var $row = $(this);
          var n = $.trim($row.find('input[name="setting[name][]"]').val() || '');
          var v = $.trim($row.find('input[name="setting[value][]"]').val() || '');

          if (n && !v) {
            $row.find('input[name="setting[value][]"]').addClass('is-invalid');
            hasError = true;
          }
        });

        if (hasError) return { ok: false, message: null };
        return { ok: true };
      },

      cleanupRow: function ($row) {
        var n = $.trim($row.find('input[name="setting[name][]"]').val() || '');
        var v = $.trim($row.find('input[name="setting[value][]"]').val() || '');
        return (!n && !v);
      }
    });
})(jQuery);
