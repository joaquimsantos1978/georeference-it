<x-layouts.georef>
    <div id="georef-wrap" style="position:relative; height:100%; width:100%; display:flex; flex-direction:row;">

        {{-- LEFT PANEL: focus area + locality + occurrences --}}
        <div id="left-panel" style="width:260px; flex-shrink:0; z-index:10; display:flex; flex-direction:column; height:100%; overflow:hidden; border-right:1px solid #e5e7eb;"
            class="bg-white dark:bg-gray-900">

            {{-- Focus area --}}
            <div style="flex-shrink:0; border-bottom:1px solid #d1d5db; padding:8px 12px; position:relative;">
                <div style="margin-bottom:4px;">
                    <span class="text-xs font-medium text-gray-500 uppercase tracking-wide">{{ __('Focus area') }}</span>
                    <p style="font-size:10px;color:#9ca3af;margin:1px 0 4px">{{ __('Filter localities to georeference by area') }}</p>
                </div>
                <div style="display:flex;align-items:center;gap:6px;position:relative;">
                    <input type="text" id="focus-input" placeholder="{{ __('e.g. Redinha, Serra da Estrela...') }}"
                        autocomplete="off"
                        class="flex-1 text-xs panel-input border border-gray-200 rounded px-2 py-1.5 focus:outline-none focus:ring-1 focus:ring-green-500">
                    <button id="focus-clear" title="{{ __('Clear focus') }}" style="display:none;font-size:14px;background:none;border:none;cursor:pointer;color:#9ca3af;line-height:1;">×</button>
                    <span id="focus-hint" style="font-size:10px;color:#9ca3af;white-space:nowrap;display:none;"></span>
                </div>
                <div id="focus-dropdown" class="bg-white dark:bg-gray-800 dark:border-gray-700 dark:text-gray-100" style="display:none;position:absolute;left:0;right:0;border:1px solid #e5e7eb;border-top:none;border-radius:0 0 6px 6px;z-index:50;box-shadow:0 4px 12px rgba(0,0,0,0.08);max-height:200px;overflow-y:auto;"></div>
                <div id="dataset-filter-badge" style="display:none;margin-top:6px;font-size:10px;color:#16a34a;align-items:center;gap:4px;">
                    <span>{{ __('Dataset') }}: <span id="dataset-filter-name" style="font-weight:600"></span></span>
                    <button id="dataset-filter-clear" title="{{ __('Clear dataset filter') }}" type="button" style="background:none;border:none;cursor:pointer;color:#9ca3af;line-height:1;font-size:14px;">×</button>
                </div>
                <div id="project-filter-badge" style="{{ $projectTitle ? 'display:flex' : 'display:none' }};margin-top:6px;font-size:10px;color:#16a34a;align-items:center;gap:4px;">
                    <span>{{ __('Project') }}: <span id="project-filter-name" style="font-weight:600">{{ $projectTitle }}</span></span>
                    <button id="project-filter-clear" title="{{ __('Clear project filter') }}" type="button" style="background:none;border:none;cursor:pointer;color:#9ca3af;line-height:1;font-size:14px;">×</button>
                </div>
                <div id="adhoc-filter-badge" style="display:none;margin-top:6px;font-size:10px;color:#16a34a;align-items:center;gap:4px;">
                    <span>{{ __('Advanced search active') }}</span>
                    <button id="adhoc-filter-clear" title="{{ __('Clear advanced search') }}" type="button" style="background:none;border:none;cursor:pointer;color:#9ca3af;line-height:1;font-size:14px;">×</button>
                </div>

                <div class="mt-1.5" x-data="advancedSearch()">
                    <button type="button" @click="open = true" class="text-xs text-gray-500 hover:text-green-600 flex items-center gap-1">
                        🔍 {{ __('Advanced search') }}
                    </button>

                    {{-- Floating modal (not a dropdown squeezed into the 260px left panel) —
                         fixed overlay, centered, with its own width so the criteria builder
                         rows (field/operator/value) have room to breathe. `display:flex` is
                         a class, not inline style — Alpine's x-show clears the inline
                         `display` property entirely when showing (rather than restoring a
                         specific value), which left this falling back to the browser's
                         default block display and pinned left instead of centered; a class
                         rule isn't touched by that. --}}
                    {{-- z-index 10000: above every other overlay on this page (map tooltips
                         and popups peak at 9999, the video modal at 2000) so it can never
                         end up visually under the map's own locality-search bar or history
                         dropdown regardless of Leaflet's internal pane stacking. --}}
                    <div x-show="open" x-cloak class="flex items-start justify-center"
                         @click.self="open = false" @keydown.escape.window="open = false"
                         style="position:fixed;top:0;right:0;bottom:0;left:0;z-index:10000;background:rgba(0,0,0,0.4);padding-top:8vh;">
                        <div @click.stop
                             class="bg-white dark:bg-gray-800 dark:border-gray-700 border border-gray-200 rounded-lg shadow-2xl p-4 space-y-3"
                             style="width:440px;max-width:92vw;max-height:80vh;overflow-y:auto;">

                            <div class="flex items-center justify-between pb-1 border-b border-gray-100 dark:border-gray-700">
                                <h3 class="text-sm font-semibold text-gray-700 dark:text-gray-200">🔍 {{ __('Advanced search') }}</h3>
                                <button type="button" @click="open = false" title="{{ __('Close') }}"
                                        class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 text-xl leading-none px-1">×</button>
                            </div>

                            <div>
                                <label class="block text-xs font-medium text-gray-500 mb-1">{{ __('Country') }}</label>
                                <select x-model="country" class="w-full text-xs border border-gray-200 dark:border-gray-700 rounded px-2 py-1.5 bg-white dark:bg-gray-800">
                                    <option value="">{{ __('All countries') }}</option>
                                    <template x-for="c in countryOptions" :key="c.code">
                                        <option :value="c.code" x-text="c.name"></option>
                                    </template>
                                </select>
                            </div>

                            <div>
                                <label class="block text-xs font-medium text-gray-500 mb-1">{{ __('Dataset key') }}</label>
                                <input type="text" x-model="dataset" placeholder="{{ __('GBIF dataset key (optional)') }}"
                                       class="w-full text-xs border border-gray-200 dark:border-gray-700 rounded px-2 py-1.5">
                            </div>

                            <div>
                                <label class="block text-xs font-medium text-gray-500 mb-1">{{ __('Criteria (all must match)') }}</label>
                                <template x-for="(cond, i) in conditions" :key="i">
                                    <div class="flex gap-1 items-center mb-1">
                                        <select x-model="cond.field" @change="onFieldChange(cond)" class="text-xs border border-gray-200 dark:border-gray-700 rounded px-1 py-1 flex-1">
                                            <option value="">{{ __('Field...') }}</option>
                                            @foreach(\App\Models\Project::ALLOWED_CRITERIA_FIELDS as $field)
                                            <option value="{{ $field }}">{{ $field }}</option>
                                            @endforeach
                                        </select>
                                        <select @change="cond.operator = $event.target.value" class="text-xs border border-gray-200 dark:border-gray-700 rounded px-1 py-1">
                                            <template x-for="op in operatorsFor(cond.field)" :key="op">
                                                <option :value="op" :selected="cond.operator === op" x-text="operatorLabels[op]"></option>
                                            </template>
                                        </select>
                                        <select x-model="cond.value" x-show="dropdownFields.includes(cond.field)"
                                                class="text-xs border border-gray-200 dark:border-gray-700 rounded px-1 py-1 flex-1">
                                            <option value="">{{ __('Select...') }}</option>
                                            <template x-for="opt in (dropdownOptions[cond.field] || [])" :key="opt">
                                                <option :value="opt" x-text="opt"></option>
                                            </template>
                                        </select>
                                        <input type="text" x-model="cond.value" x-show="!dropdownFields.includes(cond.field)" placeholder="{{ __('Value') }}"
                                               class="text-xs border border-gray-200 dark:border-gray-700 rounded px-1 py-1 flex-1">
                                        <button type="button" @click="conditions.splice(i, 1)" x-show="conditions.length > 1"
                                                class="text-gray-400 hover:text-red-500 text-sm px-1">×</button>
                                    </div>
                                </template>
                                <button type="button" @click="conditions.push({field:'', operator:'equals', value:''})"
                                        class="text-xs text-green-600 hover:underline">{{ __('+ Add condition') }}</button>
                            </div>

                            <div class="flex items-center gap-2 pt-2 border-t border-gray-100 dark:border-gray-700">
                                <button type="button" @click="apply()" class="text-xs bg-green-600 hover:bg-green-700 text-white px-3 py-1.5 rounded-lg">
                                    {{ __('Apply') }}
                                </button>
                                @auth
                                <button type="button" @click="saveAsProject()" class="text-xs text-gray-500 hover:text-gray-700">
                                    {{ __('Save as project...') }}
                                </button>
                                @endauth
                            </div>
                        </div>
                    </div>
                </div>

                {{-- hidden country select kept for auto-detect --}}
                <select id="country-select" style="display:none;" class="text-xs border border-gray-200 dark:border-gray-700 rounded px-2 py-1.5 bg-white dark:bg-gray-800">
    <option value="">{{ __('All countries') }}</option>
    <option value="AF">Afghanistan</option>
    <option value="AL">Albania</option>
    <option value="DZ">Algeria</option>
    <option value="AD">Andorra</option>
    <option value="AO">Angola</option>
    <option value="AG">Antigua and Barbuda</option>
    <option value="AR">Argentina</option>
    <option value="AM">Armenia</option>
    <option value="AU">Australia</option>
    <option value="AT">Austria</option>
    <option value="AZ">Azerbaijan</option>
    <option value="BS">Bahamas</option>
    <option value="BH">Bahrain</option>
    <option value="BD">Bangladesh</option>
    <option value="BB">Barbados</option>
    <option value="BY">Belarus</option>
    <option value="BE">Belgium</option>
    <option value="BZ">Belize</option>
    <option value="BJ">Benin</option>
    <option value="BT">Bhutan</option>
    <option value="BO">Bolivia</option>
    <option value="BA">Bosnia and Herzegovina</option>
    <option value="BW">Botswana</option>
    <option value="BR">Brazil</option>
    <option value="BN">Brunei</option>
    <option value="BG">Bulgaria</option>
    <option value="BF">Burkina Faso</option>
    <option value="BI">Burundi</option>
    <option value="CV">Cape Verde</option>
    <option value="KH">Cambodia</option>
    <option value="CM">Cameroon</option>
    <option value="CA">Canada</option>
    <option value="CF">Central African Republic</option>
    <option value="TD">Chad</option>
    <option value="CL">Chile</option>
    <option value="CN">China</option>
    <option value="CO">Colombia</option>
    <option value="KM">Comoros</option>
    <option value="CG">Congo</option>
    <option value="CD">Congo (DR)</option>
    <option value="CR">Costa Rica</option>
    <option value="HR">Croatia</option>
    <option value="CU">Cuba</option>
    <option value="CY">Cyprus</option>
    <option value="CZ">Czech Republic</option>
    <option value="DK">Denmark</option>
    <option value="DJ">Djibouti</option>
    <option value="DM">Dominica</option>
    <option value="DO">Dominican Republic</option>
    <option value="EC">Ecuador</option>
    <option value="EG">Egypt</option>
    <option value="SV">El Salvador</option>
    <option value="GQ">Equatorial Guinea</option>
    <option value="ER">Eritrea</option>
    <option value="EE">Estonia</option>
    <option value="SZ">Eswatini</option>
    <option value="ET">Ethiopia</option>
    <option value="FJ">Fiji</option>
    <option value="FI">Finland</option>
    <option value="FR">France</option>
    <option value="GA">Gabon</option>
    <option value="GM">Gambia</option>
    <option value="GE">Georgia</option>
    <option value="DE">Germany</option>
    <option value="GH">Ghana</option>
    <option value="GR">Greece</option>
    <option value="GD">Grenada</option>
    <option value="GT">Guatemala</option>
    <option value="GN">Guinea</option>
    <option value="GW">Guinea-Bissau</option>
    <option value="GY">Guyana</option>
    <option value="HT">Haiti</option>
    <option value="HN">Honduras</option>
    <option value="HU">Hungary</option>
    <option value="IS">Iceland</option>
    <option value="IN">India</option>
    <option value="ID">Indonesia</option>
    <option value="IR">Iran</option>
    <option value="IQ">Iraq</option>
    <option value="IE">Ireland</option>
    <option value="IL">Israel</option>
    <option value="IT">Italy</option>
    <option value="JM">Jamaica</option>
    <option value="JP">Japan</option>
    <option value="JO">Jordan</option>
    <option value="KZ">Kazakhstan</option>
    <option value="KE">Kenya</option>
    <option value="KI">Kiribati</option>
    <option value="KW">Kuwait</option>
    <option value="KG">Kyrgyzstan</option>
    <option value="LA">Laos</option>
    <option value="LV">Latvia</option>
    <option value="LB">Lebanon</option>
    <option value="LS">Lesotho</option>
    <option value="LR">Liberia</option>
    <option value="LY">Libya</option>
    <option value="LI">Liechtenstein</option>
    <option value="LT">Lithuania</option>
    <option value="LU">Luxembourg</option>
    <option value="MG">Madagascar</option>
    <option value="MW">Malawi</option>
    <option value="MY">Malaysia</option>
    <option value="MV">Maldives</option>
    <option value="ML">Mali</option>
    <option value="MT">Malta</option>
    <option value="MH">Marshall Islands</option>
    <option value="MR">Mauritania</option>
    <option value="MU">Mauritius</option>
    <option value="MX">Mexico</option>
    <option value="FM">Micronesia</option>
    <option value="MD">Moldova</option>
    <option value="MC">Monaco</option>
    <option value="MN">Mongolia</option>
    <option value="ME">Montenegro</option>
    <option value="MA">Morocco</option>
    <option value="MZ">Mozambique</option>
    <option value="MM">Myanmar</option>
    <option value="NA">Namibia</option>
    <option value="NR">Nauru</option>
    <option value="NP">Nepal</option>
    <option value="NL">Netherlands</option>
    <option value="NZ">New Zealand</option>
    <option value="NI">Nicaragua</option>
    <option value="NE">Niger</option>
    <option value="NG">Nigeria</option>
    <option value="NO">Norway</option>
    <option value="OM">Oman</option>
    <option value="PK">Pakistan</option>
    <option value="PW">Palau</option>
    <option value="PA">Panama</option>
    <option value="PG">Papua New Guinea</option>
    <option value="PY">Paraguay</option>
    <option value="PE">Peru</option>
    <option value="PH">Philippines</option>
    <option value="PL">Poland</option>
    <option value="PT">Portugal</option>
    <option value="QA">Qatar</option>
    <option value="RO">Romania</option>
    <option value="RU">Russia</option>
    <option value="RW">Rwanda</option>
    <option value="KN">Saint Kitts and Nevis</option>
    <option value="LC">Saint Lucia</option>
    <option value="VC">Saint Vincent and the Grenadines</option>
    <option value="WS">Samoa</option>
    <option value="SM">San Marino</option>
    <option value="ST">Sao Tome and Principe</option>
    <option value="SA">Saudi Arabia</option>
    <option value="SN">Senegal</option>
    <option value="RS">Serbia</option>
    <option value="SC">Seychelles</option>
    <option value="SL">Sierra Leone</option>
    <option value="SG">Singapore</option>
    <option value="SK">Slovakia</option>
    <option value="SI">Slovenia</option>
    <option value="SB">Solomon Islands</option>
    <option value="SO">Somalia</option>
    <option value="ZA">South Africa</option>
    <option value="SS">South Sudan</option>
    <option value="ES">Spain</option>
    <option value="LK">Sri Lanka</option>
    <option value="SD">Sudan</option>
    <option value="SR">Suriname</option>
    <option value="SE">Sweden</option>
    <option value="CH">Switzerland</option>
    <option value="SY">Syria</option>
    <option value="TW">Taiwan</option>
    <option value="TJ">Tajikistan</option>
    <option value="TZ">Tanzania</option>
    <option value="TH">Thailand</option>
    <option value="TL">Timor-Leste</option>
    <option value="TG">Togo</option>
    <option value="TO">Tonga</option>
    <option value="TT">Trinidad and Tobago</option>
    <option value="TN">Tunisia</option>
    <option value="TR">Turkey</option>
    <option value="TM">Turkmenistan</option>
    <option value="TV">Tuvalu</option>
    <option value="UG">Uganda</option>
    <option value="UA">Ukraine</option>
    <option value="AE">United Arab Emirates</option>
    <option value="GB">United Kingdom</option>
    <option value="US">United States</option>
    <option value="UY">Uruguay</option>
    <option value="UZ">Uzbekistan</option>
    <option value="VU">Vanuatu</option>
    <option value="VE">Venezuela</option>
    <option value="VN">Vietnam</option>
    <option value="YE">Yemen</option>
    <option value="ZM">Zambia</option>
    <option value="ZW">Zimbabwe</option>
                </select>
                <span id="country-sync-status" style="font-size:10px;color:#9ca3af;display:none;"></span>
            </div>

            {{-- Locality + Nominatim --}}
            <div class="p-3 border-b border-gray-300 dark:border-gray-700 shrink-0">
                <div id="occurrence-loading" class="text-center py-4 text-gray-400 text-xs">{{ __('Loading occurrences...') }}</div>
                <div id="group-gone" class="hidden text-center py-4 px-1 text-xs text-gray-400">
                    <p id="group-gone-text" style="margin-bottom:8px;">{{ __('This locality no longer exists — it was likely merged into another one during a data refresh.') }}</p>
                    <p id="group-error-text" class="hidden" style="margin-bottom:8px;">{{ __('This locality could not be loaded right now. Please try again in a moment.') }}</p>
                    <p id="gbif-notfound-text" class="hidden" style="margin-bottom:8px;">{{ __('This specimen is not in georeference.it yet — it may not have been imported. You can georeference other localities in the meantime.') }}</p>
                    <button onclick="loadNextGroup()" style="font-size:11px;padding:6px 14px;border-radius:6px;border:1px solid #16a34a;color:#16a34a;background:white;cursor:pointer;">{{ __('Go to next locality') }}</button>
                </div>
                <div id="occurrence-info" class="hidden">
                    <div style="margin-bottom:5px;">
                        <span class="text-xs font-medium text-gray-500 uppercase tracking-wide">{{ __('Location to georeference') }}</span>
                    </div>
                    <div style="display:flex;align-items:flex-start;gap:4px;margin-bottom:6px;">
                        <div id="locality-fields" class="space-y-0.5 flex-1"></div>
                        <button id="share-btn" title="{{ __('Copy link to this locality') }}"
                            style="flex-shrink:0;padding:3px 7px;border:1px solid #e5e7eb;border-radius:4px;background:white;cursor:pointer;color:#16a34a;font-size:11px;margin-top:1px;"
                            onmouseover="this.style.background='#f0fdf4'" onmouseout="this.style.background='white'">🔗</button>
                    </div>
                </div>
            </div>

            {{-- Occurrences list (takes remaining space) --}}
            <div id="occ-section" class="p-3" style="flex:1;min-height:0;display:flex;flex-direction:column;overflow:hidden;">
                <div style="flex-shrink:0;margin-bottom:4px;">
                    <span id="occ-panel-label" class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">{{ __('Occurrences without coordinates') }}</span>
                    <div id="occurrence-count" class="text-xs text-gray-400 mt-0.5"></div>
                </div>
                <p id="occ-panel-hint" class="text-xs text-gray-400 italic mb-1" style="flex-shrink:0;">{{ __('Uncheck to exclude from this georeference:') }}</p>
                <div id="occ-select-controls" class="hidden mb-1" style="flex-shrink:0;">
                    <div class="flex flex-wrap gap-1 items-center">
                        <button onclick="occSelectAll(true)"  class="text-xs px-2 py-0.5 rounded-full border border-gray-300 hover:bg-gray-100 text-gray-600">{{ __('All') }}</button>
                        <button onclick="occSelectAll(false)" class="text-xs px-2 py-0.5 rounded-full border border-gray-300 hover:bg-gray-100 text-gray-600">{{ __('None') }}</button>
                        <select id="inst-filter" onchange="occSelectByInstitution(this.value)" class="text-xs border border-gray-200 rounded py-0.5 bg-white text-gray-600 max-w-full" style="max-width:150px;padding-left:6px;padding-right:25px;text-overflow:ellipsis;">
                            <option value="">{{ __('All institutions') }}</option>
                        </select>
                    </div>
                </div>
                <div id="occurrences-list" class="space-y-0.5 overflow-y-auto" style="flex:1;min-height:0;"></div>
                <button id="load-more-occ-btn" onclick="loadMoreUngeoref()" style="display:none;width:100%;margin-top:6px;font-size:11px;padding:5px;border-radius:6px;border:1px solid #e5e7eb;color:#6b7280;background:white;cursor:pointer;flex-shrink:0;">{{ __('Load more') }}</button>
            </div>
        </div>

        {{-- SPECIMENS PANEL (mobile only shell — occ-section is moved here by JS on mobile) --}}
        <div id="specimens-panel" class="bg-white dark:bg-gray-900" style="display:none;"></div>

        {{-- Occurrence popup (draggable window, like image viewer) --}}
        <div id="occ-popup" style="display:none;position:absolute;top:60px;right:340px;z-index:30;width:320px;height:380px;min-width:220px;min-height:180px;"
            class="bg-white dark:bg-gray-900 rounded-lg shadow-2xl border border-gray-200 dark:border-gray-700 flex flex-col overflow-hidden">
            <div id="occ-popup-bar" class="flex items-center justify-between px-3 py-1.5 bg-gray-100 dark:bg-gray-800 cursor-move select-none shrink-0 border-b border-gray-200 dark:border-gray-700">
                <span class="text-xs text-gray-500 truncate flex-1 mr-2">{{ __('Georeferenced occurrences in cluster') }}</span>
                <button onclick="document.getElementById('occ-popup').style.display='none'" class="text-gray-400 hover:text-gray-600 text-sm leading-none ml-1">✕</button>
            </div>
            <div id="occ-popup-list" class="overflow-y-auto flex-1 px-3 py-2" style="min-height:0;font-size:11px;"></div>
            <div class="px-3 py-2 border-t border-gray-100 shrink-0">
                <button id="occ-popup-loadmore" onclick="fetchOccPopupPage(false)" style="display:none;width:100%;font-size:11px;padding:5px;border-radius:6px;border:1px solid #e5e7eb;color:#6b7280;background:white;cursor:pointer;">{{ __('Load more') }}</button>
            </div>
            <div id="occ-popup-resize" style="position:absolute;bottom:0;right:0;width:16px;height:16px;cursor:se-resize;z-index:10;">
                <svg viewBox="0 0 16 16" style="width:16px;height:16px;opacity:0.4;"><line x1="4" y1="16" x2="16" y2="4" stroke="#6b7280" stroke-width="1.5"/><line x1="8" y1="16" x2="16" y2="8" stroke="#6b7280" stroke-width="1.5"/><line x1="12" y1="16" x2="16" y2="12" stroke="#6b7280" stroke-width="1.5"/></svg>
            </div>
        </div>

        {{-- MAP --}}
        <div id="map" style="flex:1; position:relative; z-index:0;"></div>

        {{-- Centered locality search bar, floating over the map. One search covers both
             already-georeferenced localities on this platform and OpenStreetMap/Nominatim
             places — results from both stay listed side by side until closed. --}}
        <div id="map-search-bar-wrap" style="position:absolute;top:12px;left:260px;right:320px;z-index:20;display:flex;justify-content:center;pointer-events:none;">
            <div style="pointer-events:auto;width:100%;max-width:420px;">
                <form id="nominatim-form" class="flex gap-1" onsubmit="event.preventDefault(); searchLocality(document.getElementById('nominatim-input').value.trim());">
                    <input type="text" id="nominatim-input" name="nominatim-search" autocomplete="on"
                        class="flex-1 text-xs panel-input border border-gray-200 rounded-lg px-3 py-2 focus:outline-none focus:ring-1 focus:ring-green-500"
                        style="background:white;box-shadow:0 1px 4px rgba(0,0,0,0.15);"
                        placeholder="{{ __('Search place name to find coordinates...') }}">
                    <button id="nominatim-btn" type="submit" title="{{ __('Search') }}"
                        class="text-xs bg-white border border-gray-200 px-2.5 py-2 rounded-lg hover:bg-gray-50 shrink-0"
                        style="box-shadow:0 1px 4px rgba(0,0,0,0.15);">🔍</button>
                </form>
                {{-- Widens on its own up to max-width when both columns have room; the two
                     sections wrap to a single column below that via flex-wrap, no separate
                     mobile/tablet layout needed. --}}
                <div id="nominatim-results" class="mt-1 overflow-y-auto bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-700 rounded-lg"
                    style="display:none;max-height:340px;box-shadow:0 4px 12px rgba(0,0,0,0.15);width:max-content;max-width:min(760px, calc(100vw - 620px));">
                    <div class="bg-white dark:bg-gray-900" style="position:sticky;top:0;z-index:2;display:flex;align-items:center;justify-content:space-between;gap:8px;padding:4px 6px;border-bottom:1px solid #f3f4f6;">
                        <div id="locality-filter-toggle" style="display:flex;gap:2px;background:#f3f4f6;border-radius:6px;padding:2px;">
                            <button type="button" id="locality-filter-both"   onclick="setLocalityResultsFilter('both')"   style="font-size:10px;padding:2px 7px;border-radius:4px;border:none;cursor:pointer;background:#16a34a;color:white;font-weight:600;">{{ __('Both') }}</button>
                            <button type="button" id="locality-filter-osm"    onclick="setLocalityResultsFilter('osm')"    style="font-size:10px;padding:2px 7px;border-radius:4px;border:none;cursor:pointer;">{{ __('OpenStreetMap') }}</button>
                            <button type="button" id="locality-filter-georef" onclick="setLocalityResultsFilter('georef')" style="font-size:10px;padding:2px 7px;border-radius:4px;border:none;cursor:pointer;">{{ __('Georeferenced') }}</button>
                        </div>
                        <button type="button" onclick="closeLocalitySearchResults()" title="{{ __('Close') }}" style="font-size:11px;color:#9ca3af;background:none;border:none;cursor:pointer;padding:2px 4px;flex-shrink:0;">✕</button>
                    </div>
                    <div style="display:flex;flex-wrap:wrap;align-items:flex-start;">
                        <div id="osm-results-section" style="display:none;padding:4px 6px 6px;flex:1 1 260px;min-width:240px;max-width:100%;">
                            <div style="font-size:10px;font-weight:600;color:#6b7280;text-transform:uppercase;letter-spacing:.03em;padding:2px 2px 4px;">{{ __('OpenStreetMap') }}</div>
                            <div id="osm-results-list" class="space-y-1"></div>
                        </div>
                        <div id="sys-sugg-section" style="display:none;padding:4px 6px 6px;flex:1 1 260px;min-width:240px;max-width:100%;">
                            <div style="display:flex;align-items:center;justify-content:space-between;gap:6px;padding:2px 2px 4px;">
                                <div style="font-size:10px;font-weight:600;color:#16a34a;text-transform:uppercase;letter-spacing:.03em;">{{ __('Already georeferenced') }}</div>
                                @auth
                                <label style="display:flex;align-items:center;gap:3px;font-size:10px;color:#6b7280;cursor:pointer;white-space:nowrap;">
                                    <input type="checkbox" id="sys-sugg-mine" onchange="onSysSuggMineChange()" style="width:11px;height:11px;">
                                    {{ __('Only by me') }}
                                </label>
                                @endauth
                            </div>
                            <div id="sys-sugg-list" style="font-size:11px;"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Map loading overlay --}}
        <div id="map-loading" style="display:none;position:fixed;top:0;left:0;right:0;bottom:0;z-index:15;background:rgba(255,255,255,0.88);backdrop-filter:blur(2px);align-items:center;justify-content:center;flex-direction:column;gap:16px;pointer-events:none;">
            <img src="{{ asset('images/loading-search.gif') }}" alt="" width="200" style="display:block;">
        </div>
        <div style="display:none">{{-- SVG fallback below, kept for reference --}}<svg viewBox="0 0 180 160" width="200" height="178" xmlns="http://www.w3.org/2000/svg" style="overflow:visible;display:none;">
                <style>
                    #ov-head  { animation: ov-shake 0.35s ease-in-out infinite alternate; transform-origin: 90px 52px; }
                    #ov-arml  { animation: ov-arml  0.6s ease-in-out infinite alternate; transform-origin: 78px 78px; }
                    #ov-armr  { animation: ov-armr  0.6s ease-in-out infinite alternate; transform-origin: 102px 78px; }
                    #ov-sw1   { animation: ov-sw 1s  0s   ease-in-out infinite; }
                    #ov-sw2   { animation: ov-sw 1s  .33s ease-in-out infinite; }
                    #ov-sw3   { animation: ov-sw 1s  .66s ease-in-out infinite; }
                    #ov-fp1   { animation: ov-fly 1.8s 0s   ease-in-out infinite; transform-origin: 30px 80px; }
                    #ov-fp2   { animation: ov-fly 2.1s 0.3s ease-in-out infinite; transform-origin: 150px 70px; }
                    #ov-fp3   { animation: ov-fly 1.6s 0.7s ease-in-out infinite; transform-origin: 55px 60px; }
                    #ov-fp4   { animation: ov-fly 2.3s 0.1s ease-in-out infinite; transform-origin: 130px 85px; }
                    #ov-d1    { animation: ov-dot 1.2s 0s   ease-in-out infinite; }
                    #ov-d2    { animation: ov-dot 1.2s .4s  ease-in-out infinite; }
                    #ov-d3    { animation: ov-dot 1.2s .8s  ease-in-out infinite; }
                    @keyframes ov-shake { from{transform:rotate(-8deg)} to{transform:rotate(8deg)} }
                    @keyframes ov-arml  { from{transform:rotate(-25deg)} to{transform:rotate(-5deg)} }
                    @keyframes ov-armr  { from{transform:rotate(5deg)}  to{transform:rotate(25deg)} }
                    @keyframes ov-sw    { 0%,100%{opacity:0;transform:translateY(0) scale(.6)} 40%{opacity:1} 80%{opacity:0;transform:translateY(-12px) scale(1)} }
                    @keyframes ov-fly   { 0%,100%{transform:rotate(0deg) translateY(0)} 50%{transform:rotate(12deg) translateY(-8px)} }
                    @keyframes ov-dot   { 0%,100%{opacity:.15} 50%{opacity:1} }
                </style>

                {{-- pile of papers (bottom) --}}
                {{-- back stack left --}}
                <rect x="8"  y="118" width="44" height="30" rx="2" fill="white" stroke="#1f2937" stroke-width="2" transform="rotate(-12,30,133)"/>
                <rect x="12" y="116" width="44" height="30" rx="2" fill="white" stroke="#1f2937" stroke-width="2" transform="rotate(-6,34,131)"/>
                <rect x="14" y="114" width="44" height="30" rx="2" fill="white" stroke="#1f2937" stroke-width="2"/>
                {{-- back stack right --}}
                <rect x="124" y="118" width="44" height="30" rx="2" fill="white" stroke="#1f2937" stroke-width="2" transform="rotate(12,146,133)"/>
                <rect x="122" y="116" width="44" height="30" rx="2" fill="white" stroke="#1f2937" stroke-width="2" transform="rotate(6,144,131)"/>
                <rect x="120" y="114" width="44" height="30" rx="2" fill="white" stroke="#1f2937" stroke-width="2"/>
                {{-- center pile --}}
                <rect x="62" y="120" width="56" height="28" rx="2" fill="white" stroke="#1f2937" stroke-width="2" transform="rotate(-4,90,134)"/>
                <rect x="60" y="118" width="60" height="28" rx="2" fill="white" stroke="#1f2937" stroke-width="2" transform="rotate(3,90,132)"/>
                <rect x="58" y="115" width="64" height="32" rx="2" fill="white" stroke="#1f2937" stroke-width="2"/>
                {{-- lines on front papers --}}
                <line x1="65" y1="122" x2="115" y2="122" stroke="#d1d5db" stroke-width="1.5"/>
                <line x1="65" y1="128" x2="110" y2="128" stroke="#d1d5db" stroke-width="1.5"/>
                <line x1="65" y1="134" x2="115" y2="134" stroke="#d1d5db" stroke-width="1.5"/>
                <line x1="65" y1="140" x2="108" y2="140" stroke="#d1d5db" stroke-width="1.5"/>

                {{-- flying papers --}}
                <g id="ov-fp1"><rect x="14" y="66" width="36" height="28" rx="2" fill="white" stroke="#1f2937" stroke-width="2" transform="rotate(-20,32,80)"/><line x1="18" y1="75" x2="44" y2="71" stroke="#d1d5db" stroke-width="1.2"/><line x1="18" y1="81" x2="42" y2="77" stroke="#d1d5db" stroke-width="1.2"/><line x1="18" y1="87" x2="44" y2="83" stroke="#d1d5db" stroke-width="1.2"/></g>
                <g id="ov-fp2"><rect x="126" y="56" width="36" height="28" rx="2" fill="white" stroke="#1f2937" stroke-width="2" transform="rotate(18,144,70)"/><line x1="130" y1="66" x2="156" y2="63" stroke="#d1d5db" stroke-width="1.2"/><line x1="130" y1="72" x2="154" y2="69" stroke="#d1d5db" stroke-width="1.2"/><line x1="130" y1="78" x2="156" y2="75" stroke="#d1d5db" stroke-width="1.2"/></g>
                <g id="ov-fp3"><rect x="46" y="44" width="30" height="24" rx="2" fill="white" stroke="#1f2937" stroke-width="2" transform="rotate(-8,61,56)"/><line x1="50" y1="52" x2="72" y2="51" stroke="#d1d5db" stroke-width="1.2"/><line x1="50" y1="58" x2="70" y2="57" stroke="#d1d5db" stroke-width="1.2"/></g>
                <g id="ov-fp4"><rect x="104" y="48" width="30" height="24" rx="2" fill="white" stroke="#1f2937" stroke-width="2" transform="rotate(10,119,60)"/><line x1="108" y1="56" x2="130" y2="58" stroke="#d1d5db" stroke-width="1.2"/><line x1="108" y1="62" x2="128" y2="64" stroke="#d1d5db" stroke-width="1.2"/></g>

                {{-- torso (buried in papers) --}}
                <rect x="78" y="88" width="24" height="32" rx="6" fill="white" stroke="#1f2937" stroke-width="2.5"/>

                {{-- left arm raised --}}
                <g id="ov-arml">
                    <line x1="78" y1="94" x2="54" y2="72" stroke="#1f2937" stroke-width="2.5" stroke-linecap="round"/>
                    {{-- hand --}}
                    <line x1="54" y1="72" x2="48" y2="65" stroke="#1f2937" stroke-width="2" stroke-linecap="round"/>
                    <line x1="54" y1="72" x2="51" y2="63" stroke="#1f2937" stroke-width="2" stroke-linecap="round"/>
                    <line x1="54" y1="72" x2="56" y2="63" stroke="#1f2937" stroke-width="2" stroke-linecap="round"/>
                    <line x1="54" y1="72" x2="61" y2="65" stroke="#1f2937" stroke-width="2" stroke-linecap="round"/>
                </g>

                {{-- right arm raised --}}
                <g id="ov-armr">
                    <line x1="102" y1="94" x2="126" y2="72" stroke="#1f2937" stroke-width="2.5" stroke-linecap="round"/>
                    {{-- hand --}}
                    <line x1="126" y1="72" x2="132" y2="65" stroke="#1f2937" stroke-width="2" stroke-linecap="round"/>
                    <line x1="126" y1="72" x2="129" y2="63" stroke="#1f2937" stroke-width="2" stroke-linecap="round"/>
                    <line x1="126" y1="72" x2="124" y2="63" stroke="#1f2937" stroke-width="2" stroke-linecap="round"/>
                    <line x1="126" y1="72" x2="119" y2="65" stroke="#1f2937" stroke-width="2" stroke-linecap="round"/>
                </g>

                {{-- head --}}
                <g id="ov-head">
                    <circle cx="90" cy="64" r="16" fill="white" stroke="#1f2937" stroke-width="2.5"/>
                    {{-- wide panic eyes --}}
                    <circle cx="83" cy="62" r="4.5" fill="white" stroke="#1f2937" stroke-width="2"/>
                    <circle cx="97" cy="62" r="4.5" fill="white" stroke="#1f2937" stroke-width="2"/>
                    <circle cx="84" cy="63" r="2" fill="#1f2937"/>
                    <circle cx="98" cy="63" r="2" fill="#1f2937"/>
                    {{-- panic mouth --}}
                    <path d="M83 72 Q90 68 97 72" fill="none" stroke="#1f2937" stroke-width="2" stroke-linecap="round"/>
                    {{-- eyebrows worried --}}
                    <line x1="79" y1="56" x2="87" y2="58" stroke="#1f2937" stroke-width="2" stroke-linecap="round"/>
                    <line x1="93" y1="58" x2="101" y2="56" stroke="#1f2937" stroke-width="2" stroke-linecap="round"/>
                </g>

                {{-- sweat drops --}}
                <path id="ov-sw1" d="M107 44 Q109 40 111 44 Q111 48 107 44Z" fill="none" stroke="#1f2937" stroke-width="1.5"/>
                <path id="ov-sw2" d="M115 52 Q117 48 119 52 Q119 56 115 52Z" fill="none" stroke="#1f2937" stroke-width="1.5"/>
                <path id="ov-sw3" d="M104 36 Q106 32 108 36 Q108 40 104 36Z" fill="none" stroke="#1f2937" stroke-width="1.5"/>

                {{-- dots --}}
                <circle id="ov-d1" cx="82" cy="153" r="4" fill="#1f2937"/>
                <circle id="ov-d2" cx="90" cy="153" r="4" fill="#1f2937"/>
                <circle id="ov-d3" cx="98" cy="153" r="4" fill="#1f2937"/>
            </svg></div>

        {{-- Floating history button (positioned over the map) --}}
        <div style="position:absolute;top:12px;left:272px;z-index:20;">
            <div style="position:relative;display:inline-flex;align-items:center;background:white;border:1px solid #e5e7eb;border-radius:8px;box-shadow:0 2px 8px rgba(0,0,0,0.15);">
                <button id="hist-prev" disabled title="{{ __('Previous') }}"
                    style="padding:6px 10px;background:none;border:none;border-right:1px solid #e5e7eb;cursor:pointer;font-size:14px;color:#d1d5db;border-radius:8px 0 0 8px;line-height:1;">←</button>
                <button id="hist-float-btn" title="{{ __('Session history') }}"
                    style="padding:6px 8px;background:none;border:none;border-right:1px solid #e5e7eb;cursor:pointer;display:flex;align-items:center;gap:4px;">
                    <svg xmlns="http://www.w3.org/2000/svg" style="width:13px;height:13px;color:#6b7280;" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                    <span id="hist-counter" style="color:#9ca3af;font-size:11px;min-width:28px;text-align:center;">0/0</span>
                </button>
                <button id="hist-next" disabled title="{{ __('Next') }}"
                    style="padding:6px 10px;background:none;border:none;cursor:pointer;font-size:14px;color:#d1d5db;border-radius:0 8px 8px 0;line-height:1;">→</button>
                {{-- History dropdown --}}
                <div id="hist-list" style="display:none;position:absolute;top:calc(100% + 4px);left:0;min-width:300px;max-width:380px;max-height:300px;overflow-y:auto;background:white;border:1px solid #e5e7eb;border-radius:8px;box-shadow:0 4px 16px rgba(0,0,0,0.15);z-index:30;"></div>
            </div>
        </div>

        {{-- Draggable image viewer --}}
        <div id="img-viewer" style="display:none; position:absolute; top:60px; left:284px; z-index:25; width:360px; height:320px; min-width:200px; min-height:150px;"
            class="bg-white dark:bg-gray-900 rounded-xl shadow-2xl border border-gray-300 dark:border-gray-600 flex flex-col overflow-hidden">
            <div id="img-viewer-bar" class="flex items-center justify-between px-3 py-1.5 bg-gray-100 dark:bg-gray-800 cursor-move select-none shrink-0 border-b border-gray-200 dark:border-gray-700">
                <span id="img-viewer-title" class="text-xs text-gray-500 truncate flex-1 mr-2"></span>
                <div class="flex items-center gap-2 shrink-0">
                    <a id="img-viewer-link" href="#" target="_blank" class="text-xs text-green-600 hover:underline">{{ __('Full size') }}</a>
                    <button onclick="closeImgViewer()" class="text-gray-400 hover:text-gray-600 text-sm leading-none ml-1">✕</button>
                </div>
            </div>
            <div class="flex items-center gap-1 px-2 py-1 bg-gray-50 dark:bg-gray-800 shrink-0 border-b border-gray-100 dark:border-gray-700">
                <button onclick="zoomImg(-0.25)" class="text-xs bg-white dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded px-2 py-0.5 hover:bg-gray-50">−</button>
                <button onclick="zoomImg(0.25)" class="text-xs bg-white dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded px-2 py-0.5 hover:bg-gray-50">+</button>
                <button onclick="resetImgZoom()" class="text-xs bg-white dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded px-2 py-0.5 hover:bg-gray-50">1:1</button>
                <span id="img-zoom-label" class="text-xs text-gray-400 ml-1">100%</span>
                <span class="text-xs text-gray-300 ml-auto">{{ __('scroll to zoom · drag to pan') }}</span>
            </div>
            <div id="img-pan-area" class="flex-1 overflow-hidden relative cursor-grab" style="background:#f3f4f6;touch-action:none;">
                <img id="img-viewer-img" src="" alt="" style="position:absolute; transform-origin:0 0; cursor:grab; user-select:none;" draggable="false">
            </div>
            <div id="img-resize-handle" style="position:absolute; bottom:0; right:0; width:16px; height:16px; cursor:se-resize; z-index:10;">
                <svg viewBox="0 0 16 16" style="width:16px;height:16px;opacity:0.4;">
                    <line x1="4" y1="16" x2="16" y2="4" stroke="#6b7280" stroke-width="1.5"/>
                    <line x1="8" y1="16" x2="16" y2="8" stroke="#6b7280" stroke-width="1.5"/>
                    <line x1="12" y1="16" x2="16" y2="12" stroke="#6b7280" stroke-width="1.5"/>
                </svg>
            </div>
        </div>

        {{-- RIGHT PANEL: suggestions + georef form + discussion + buttons --}}
        <div id="right-panel" style="width:320px; flex-shrink:0; z-index:10; display:flex; flex-direction:column; height:100%; overflow:hidden; border-left:1px solid #e5e7eb; position:relative;"
            class="bg-white dark:bg-gray-900 shadow-2xl">

            {{-- Loading overlay --}}
            <div id="panel-overlay" style="display:none;position:absolute;inset:0;background:rgba(255,255,255,0.75);z-index:50;align-items:center;justify-content:center;backdrop-filter:blur(1px);">
                <svg style="width:32px;height:32px;animation:spin 0.8s linear infinite;color:#16a34a;" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                    <circle style="opacity:0.25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"/>
                    <path style="opacity:0.85" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/>
                </svg>
            </div>
            <style>@keyframes spin{to{transform:rotate(360deg)}}</style>

            {{-- Existing suggestions (always shown) --}}
            <div id="existing-suggestions" style="flex-shrink:0;border-bottom:1px solid #d1d5db;display:flex;flex-direction:column;max-height:40%;min-height:0;">
                <div class="px-3 pt-3 pb-1" style="flex-shrink:0;">
                    <span class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wide">{{ __('Existing suggestions') }}</span>
                </div>
                <div id="suggestions-list" class="px-3 pb-2 space-y-2 overflow-y-auto" style="flex:1;min-height:0;">
                    <p id="suggestions-empty" style="font-size:11px;color:#9ca3af;font-style:italic;padding:4px 0">{{ __('No suggestions yet for this group.') }}</p>
                </div>
                <div id="dismiss-system-row" style="display:none" class="px-3 pb-2">
                    <button id="dismiss-system-btn" class="w-full text-xs border border-amber-300 text-amber-700 bg-amber-50 hover:bg-amber-100 dark:border-amber-600 dark:text-amber-400 dark:bg-amber-900/20 rounded-lg py-1.5 font-medium">
                        {{ __('No conflict — dismiss system suggestions') }}
                    </button>
                </div>
            </div>

            {{-- Similar groups --}}
            <div id="similar-groups-wrap" style="display:none;flex-shrink:0;border-bottom:1px solid #d1d5db;">
                <div class="px-3 pt-2 pb-1" style="flex-shrink:0;">
                    <span class="text-xs font-medium text-gray-500 uppercase tracking-wide">{{ __('Similar locations') }}</span>
                    <div style="display:flex;flex-wrap:wrap;gap:4px;margin-top:4px;">
                        <button onclick="simSelectAll()" style="font-size:10px;padding:1px 6px;border-radius:4px;border:1px solid #d1d5db;background:white;cursor:pointer;color:#374151;">{{ __('All') }}</button>
                        <button onclick="simSelectNone()" style="font-size:10px;padding:1px 6px;border-radius:4px;border:1px solid #d1d5db;background:white;cursor:pointer;color:#374151;">{{ __('None') }}</button>
                        <button onclick="simSelectPending()" style="font-size:10px;padding:1px 6px;border-radius:4px;border:1px solid #fed7aa;background:#fff7ed;cursor:pointer;color:#c2410c;">{{ __('Pending') }}</button>
                        <button onclick="simSelectUngeoref()" style="font-size:10px;padding:1px 6px;border-radius:4px;border:1px solid #e5e7eb;background:#f9fafb;cursor:pointer;color:#6b7280;">{{ __('Ungeoreferenced') }}</button>
                        <button onclick="simSelectValidated()" style="font-size:10px;padding:1px 6px;border-radius:4px;border:1px solid #bbf7d0;background:#f0fdf4;cursor:pointer;color:#15803d;">{{ __('Validated') }}</button>
                    </div>
                </div>
                <div id="similar-groups-list" class="px-3 pb-2 space-y-2 overflow-y-auto" style="max-height:180px;"></div>
            </div>

            {{-- Georef form (takes remaining space) --}}
            <div class="p-4 overflow-y-auto" style="flex:1;min-height:0;">
                <div style="margin-bottom:10px;display:flex;align-items:center;justify-content:space-between;gap:6px;">
                    <span class="text-xs font-medium text-gray-500 uppercase tracking-wide">{{ __('Your georeference') }}</span>
                    <button id="not-georef-group-btn" type="button" title="{{ __('Mark this locality as not georeferenceable — no usable locality info (e.g. \'in the woods\', no country given)') }}"
                        style="flex-shrink:0;padding:3px 7px;border:1px solid #e5e7eb;border-radius:4px;background:white;cursor:pointer;color:#9ca3af;font-size:11px;white-space:nowrap;">🚫</button>
                </div>
                {{-- Mode toggle: only shown when there are suggestions --}}
                <div id="mode-toggle-wrap" style="display:none;margin-bottom:10px;">
                    <button id="mode-toggle-btn" onclick="togglePointMode()" style="width:100%;font-size:11px;font-weight:600;padding:7px;border-radius:6px;border:1.5px solid #4C9C2E;color:#4C9C2E;background:#f0fdf4;cursor:pointer;text-align:center;transition:background 0.2s,color 0.2s;">
                        + {{ __('Submit a different point') }}
                    </button>
                </div>
                <style>
                @keyframes btn-flash {
                    0%,100% { background:#f0fdf4; color:#4C9C2E; }
                    40%     { background:#4C9C2E; color:#fff; }
                }
                .btn-flash { animation: btn-flash 0.5s ease 2; }
                .dark-text  { color: #111827; }
                .sugg-card  { border: 1px solid #e5e7eb; background: #ffffff; }
                .sugg-divider { border-top: 1px solid #f3f4f6; }
                .sugg-bar-bg  { background: #f3f4f6; }
                .vote-agree-btn    { color:#16a34a;border:1px solid #16a34a;background:#f0fdf4; }
                .vote-disagree-btn { color:#ef4444;border:1px solid #ef4444;background:#fff1f2; }
                .delete-sug-btn    { color:#ef4444;border:1px solid #ef4444;background:#fff1f2; }
                .use-similar-btn   { color:#4C9C2E;border:1.5px solid #4C9C2E;background:#fff; }
                .panel-input { color: #111827; background: #ffffff; }
                /* Leaflet's default idle cursor is "grab" (as if the whole map were
                   always draggable-looking) — a plain pointer reads better at rest;
                   "grab"/"grabbing" only while an actual pan is in progress. */
                #map.leaflet-container { cursor: pointer; }
                #map.leaflet-container.map-panning { cursor: grabbing; }
                /* Forces the resize cursor everywhere for the duration of a radius-handle
                   drag — without this, the cursor reverts to whatever's under the pointer
                   (e.g. back to the map's own cursor) the instant a fast drag slips past
                   the handle's small 14px hit area, even though the resize itself
                   continues to track correctly. */
                body.resizing-radius, body.resizing-radius * { cursor: ew-resize !important; }
                @media (prefers-color-scheme: dark) {
                    .dark-text  { color: #f9fafb; }
                    .sugg-card  { border-color: #374151; background: #1f2937; }
                    .sugg-divider { border-top-color: #374151; }
                    .sugg-bar-bg  { background: #374151; }
                    .vote-agree-btn    { background: #052e16; }
                    .vote-disagree-btn { background: #2d1515; }
                    .delete-sug-btn    { background: #2d1515; }
                    .use-similar-btn   { background: #1f2937; }
                    .panel-input { color: #f9fafb; background: #1f2937; border-color: #374151; }
                    #focus-dropdown { background: #1f2937; border-color: #374151; color: #f9fafb; }
                    #area-dialog { background: #111827; color: #f9fafb; border-color: #374151; }
                }
                /* Out-of-area warning. margin:auto restores the centring Tailwind's reset removes. */
                #area-dialog { margin:auto; width:min(92vw,420px); padding:16px; font-size:13px; border:1px solid #e5e7eb; border-radius:12px; }
                #area-dialog::backdrop { background: rgba(0,0,0,0.55); }
                #area-dialog label { display:block; margin:12px 0 4px; font-size:11px; color:#9ca3af; }
                #area-dialog textarea { width:100%; border:1px solid #d1d5db; border-radius:8px; padding:6px 8px; font-size:12px; }
                #area-dialog button { padding:6px 14px; font-size:12px; border:1px solid #9ca3af; border-radius:8px; cursor:pointer; }
                #area-dialog #area-dialog-ok { background:#16a34a; border-color:#16a34a; color:#fff; }
                </style>
                <p id="map-click-hint" class="text-xs text-gray-400 mb-3 mt-0" style="display:none;">{{ __('Click on the map to place a point. Drag to adjust.') }}</p>
                <form id="georef-form" class="space-y-2">
                    <div class="flex gap-2 items-end">
                        <div class="flex-1">
                            <label class="block text-xs font-medium text-gray-500 mb-1">{{ __('Latitude') }}</label>
                            <input type="number" id="lat-input" step="0.0000001" class="w-full text-xs panel-input border border-gray-200 rounded-lg px-2 py-1.5 focus:outline-none focus:ring-1 focus:ring-green-500" placeholder="0.0000000">
                        </div>
                        <div class="flex-1">
                            <label class="block text-xs font-medium text-gray-500 mb-1">{{ __('Longitude') }}</label>
                            <input type="number" id="lng-input" step="0.0000001" class="w-full text-xs panel-input border border-gray-200 rounded-lg px-2 py-1.5 focus:outline-none focus:ring-1 focus:ring-green-500" placeholder="0.0000000">
                        </div>
                        <button type="button" id="reset-point-btn" onclick="resetPoint()" title="{{ __('Clear point') }}" style="flex-shrink:0;padding:5px 8px;border-radius:6px;border:1px solid #e5e7eb;cursor:pointer;font-size:12px;line-height:1;" class="hover:text-red-400 hover:border-red-300 bg-white dark:bg-gray-800 text-gray-400 dark:text-gray-400">✕</button>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-500 mb-1">{{ __('Uncertainty') }} <span id="uncertainty-display" class="text-green-600 font-semibold"></span></label>
                        <input type="number" id="uncertainty-input" min="1" class="w-full text-xs panel-input border border-gray-200 rounded-lg px-2 py-1.5 focus:outline-none focus:ring-1 focus:ring-green-500" placeholder="1000">
                        <input type="range" id="uncertainty-slider" min="100" max="500000" step="1000" value="1000" class="w-full mt-1 accent-green-600">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-500 mb-1">{{ __('Remarks') }}</label>
                        <textarea id="remarks-input" rows="2" class="w-full text-xs panel-input border border-gray-200 rounded-lg px-2 py-1.5 focus:outline-none focus:ring-1 focus:ring-green-500" placeholder="{{ __('Optional notes...') }}"></textarea>
                    </div>
                    @guest
                    <div>
                        <label class="block text-xs font-medium text-gray-500 mb-1">{{ __('Your name (optional)') }}</label>
                        <input type="text" id="anon-name" class="w-full text-xs panel-input border border-gray-200 rounded-lg px-2 py-1.5 focus:outline-none focus:ring-1 focus:ring-green-500" placeholder="{{ __('Anonymous') }}">
                    </div>
                    @endguest
                </form>
            </div>

            {{-- Discussion --}}
            <div id="discussion-section" class="p-3 border-t border-gray-300 dark:border-gray-700 shrink-0">
                <span class="text-xs font-medium text-gray-500 uppercase tracking-wide">{{ __('Discussion') }}</span>
                <div id="comments-list" class="mt-1 space-y-1 max-h-20 overflow-y-auto"></div>
                @auth
                <div class="mt-2 flex gap-1 items-end">
                    <textarea id="comment-input" rows="2" class="flex-1 text-xs panel-input border border-gray-200 rounded-lg px-2 py-1.5 focus:outline-none focus:ring-1 focus:ring-green-500 resize-y" placeholder="{{ __('Add a comment...') }}"></textarea>
                    <button id="comment-submit" class="text-xs bg-gray-100 dark:bg-gray-700 px-3 py-1.5 rounded-lg hover:bg-gray-200">{{ __('Send') }}</button>
                </div>
                @else
                <p class="mt-2 text-xs text-gray-400 italic">
                    {{ __('Only authenticated users can join the discussion.') }}
                    <a href="{{ route('login') }}" class="text-green-600 hover:underline">{{ __('Login') }}</a>
                    {{ __('or') }}
                    <a href="{{ route('register') }}" class="text-green-600 hover:underline">{{ __('register') }}</a>.
                </p>
                @endauth
            </div>

            {{-- Action buttons --}}
            <div class="p-3 border-t border-gray-300 dark:border-gray-700 flex gap-2 shrink-0">
                <button id="skip-btn" class="flex-1 text-sm border border-gray-200 dark:border-gray-700 text-gray-600 rounded-lg py-2 hover:bg-gray-50">{{ __('Skip') }}</button>
                <button id="submit-btn" class="flex-1 text-sm bg-green-600 text-white rounded-lg py-2 hover:bg-green-700 font-medium disabled:opacity-50 disabled:cursor-not-allowed" disabled>{{ __('Submit') }}</button>
            </div>
            <p id="submit-hint" style="display:none;font-size:10px;color:#9ca3af;text-align:center;margin-top:4px">{{ __('Check "Correct georef. occurrences" on at least one card to enable submit.') }}</p>
        </div>

        {{-- Toast: vote mode warning --}}
    <div id="vote-mode-toast" style="position:absolute;bottom:80px;left:50%;transform:translateX(-50%);z-index:500;background:rgba(17,24,39,0.88);color:#fff;font-size:12px;padding:8px 14px;border-radius:8px;pointer-events:none;opacity:0;transition:opacity 0.3s;white-space:nowrap;max-width:90vw;text-align:center;">
        {{ __("There are suggestions to review. To place a new point, click") }} <strong>+ {{ __("Submit a different point") }}</strong>.
    </div>

    {{-- Hidden stubs for dead JS references --}}
        <input type="text" id="area-search" style="display:none">
        <button id="area-search-btn" style="display:none"></button>
        <span id="area-hint" style="display:none"></span>
    </div>{{-- end #georef-wrap --}}

    {{-- Help button injected into map by JS --}}
    <button id="tut-btn" onclick="tutStart();event.stopPropagation();" title="{{ __('How to use') }}" style="display:none;position:absolute;top:10px;right:10px;z-index:999;font-size:11px;font-weight:600;color:#16a34a;background:rgba(255,255,255,0.92);border:1px solid #bbf7d0;border-radius:999px;padding:3px 10px;cursor:pointer;box-shadow:0 1px 4px rgba(0,0,0,0.12);line-height:1.6;">? {{ __('Help') }}</button>

    {{-- Tutorial overlay --}}
    <div id="tut-overlay" style="display:none;position:fixed;inset:0;z-index:1000;">
        {{-- spotlight element --}}
        <div id="tut-spot" style="position:fixed;z-index:1001;border-radius:6px;transition:all .35s cubic-bezier(.4,0,.2,1);pointer-events:none;box-shadow:0 0 0 9999px rgba(0,0,0,0.58);"></div>
        {{-- tooltip card --}}
        <div id="tut-card" style="position:fixed;z-index:1002;width:280px;background:white;border-radius:12px;box-shadow:0 8px 32px rgba(0,0,0,0.22);padding:20px;transition:all .3s cubic-bezier(.4,0,.2,1);">
            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:10px;">
                <span id="tut-step-label" style="font-size:10px;font-weight:600;color:#16a34a;text-transform:uppercase;letter-spacing:.08em;"></span>
                <button onclick="tutEnd()" style="border:none;background:none;font-size:18px;color:#9ca3af;cursor:pointer;line-height:1;padding:0;">×</button>
            </div>
            <h3 id="tut-title" style="font-size:15px;font-weight:700;color:#111827;margin:0 0 8px;"></h3>
            <p id="tut-text" style="font-size:13px;color:#6b7280;margin:0 0 16px;line-height:1.55;"></p>
            <div style="display:flex;align-items:center;justify-content:space-between;">
                <button id="tut-prev" onclick="tutStep(-1)" style="font-size:12px;border:1px solid #e5e7eb;background:white;color:#374151;padding:6px 14px;border-radius:7px;cursor:pointer;">← {{ __('Back') }}</button>
                <div id="tut-dots" style="display:flex;gap:5px;"></div>
                <button id="tut-next" onclick="tutStep(1)" style="font-size:12px;background:#16a34a;color:white;border:none;padding:6px 14px;border-radius:7px;cursor:pointer;font-weight:600;">{{ __('Next') }} →</button>
            </div>
            <button onclick="tutEnd()" style="display:block;width:100%;margin-top:10px;font-size:11px;color:#9ca3af;background:none;border:none;cursor:pointer;text-align:center;padding:4px 0;">{{ __('Skip tutorial') }}</button>
            <button onclick="tutEnd();videoOpen()" style="display:block;width:100%;margin-top:4px;font-size:11px;color:#16a34a;background:none;border:none;cursor:pointer;text-align:center;padding:4px 0;">▶ {{ __('Watch video tutorial') }}</button>
        </div>
    </div>

    {{-- Out-of-area warning, see askAreaRemark() --}}
    <dialog id="area-dialog">
        <p id="area-dialog-msg"></p>
        <label for="area-dialog-text">{{ __('Remarks') }}</label>
        <textarea id="area-dialog-text" rows="3" maxlength="1000" class="panel-input"></textarea>
        <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:12px;">
            <button type="button" id="area-dialog-cancel">{{ __('Cancel') }}</button>
            <button type="button" id="area-dialog-ok">{{ __('Submit') }}</button>
        </div>
    </dialog>

    {{-- Video modal --}}
    <div id="video-modal" onclick="if(event.target===this)videoClose()" style="display:none;position:fixed;inset:0;z-index:2000;background:rgba(0,0,0,0.75);align-items:center;justify-content:center;padding:16px;">
        <div style="position:relative;width:80%;max-width:1200px;">
            <button onclick="videoClose()" style="position:absolute;top:-36px;right:0;background:none;border:none;color:white;font-size:24px;cursor:pointer;line-height:1;">×</button>
            <div style="padding:56.25% 0 0 0;position:relative;border-radius:10px;overflow:hidden;">
                <iframe id="video-iframe" src="" frameborder="0"
                    allow="autoplay; fullscreen; picture-in-picture"
                    style="position:absolute;top:0;left:0;width:100%;height:100%;"
                    title="georeference.it tutorial">
                </iframe>
            </div>
        </div>
    </div>

    {{-- Mobile bottom bar — outside georef-wrap --}}
    {{-- Full-width locality bar shown over the map on mobile: up to 2 lines, tap to expand. The history/help/search controls are offset by its height via --mob-loc-h (set from JS). --}}
    <div id="mob-locality-bar" onclick="mobToggleLocality()" style="display:none;position:fixed;top:48px;left:0;right:0;z-index:29;background:rgba(240,253,244,0.97);border-bottom:2px solid #16a34a;padding:5px 36px 6px 12px;min-height:58px;box-sizing:border-box;align-items:center;backdrop-filter:blur(4px);box-shadow:0 1px 4px rgba(0,0,0,0.08);cursor:pointer;">
        <div style="min-width:0;flex:1;">
            <div style="font-size:9px;font-weight:700;letter-spacing:0.06em;text-transform:uppercase;color:#16a34a;line-height:1.2;margin-bottom:2px;">{{ __('Location to georeference') }}</div>
            <span id="mob-locality-text" style="font-size:13px;line-height:1.3;font-weight:500;color:#1f2937;word-break:break-word;display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:2;overflow:hidden;"></span>
        </div>
        <span id="mob-locality-chevron" style="display:none;position:absolute;right:12px;top:50%;transform:translateY(-50%);color:#9ca3af;font-size:12px;line-height:1;">▾</span>
        <span id="mob-locality-spinner" style="display:none;position:absolute;right:10px;top:50%;transform:translateY(-50%);">
            <svg style="width:13px;height:13px;animation:spin 0.8s linear infinite;color:#9ca3af;" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                <circle style="opacity:0.25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"/>
                <path style="opacity:0.75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/>
            </svg>
        </span>
    </div>

    <div id="mobile-tabs" style="position:fixed;bottom:0;left:0;right:0;z-index:201;background:white;border-top:1px solid #d1d5db;height:52px;"
        class="dark:bg-gray-900 dark:border-gray-700">
        <div style="display:flex;align-items:stretch;height:100%;">

            {{-- Left group: Location | Specimens | Georef --}}
            <div id="mob-action-bar" style="display:none;align-items:stretch;flex:1;min-width:0;" class="dark:border-gray-700">
                <button id="mob-btn-info" onclick="mobileToggle('info')"
                    style="display:flex;flex-direction:column;align-items:center;justify-content:center;gap:1px;border:none;background:none;font-size:9px;font-weight:600;color:#6b7280;cursor:pointer;flex:1;">
                    <svg xmlns="http://www.w3.org/2000/svg" style="width:18px;height:18px;" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                    </svg>
                    {{ __('Location') }}
                </button>
                <div style="width:1px;background:#d1d5db;flex-shrink:0;" class="dark:bg-gray-700"></div>
                <button id="mob-btn-specimens" onclick="mobileToggle('specimens')"
                    style="display:flex;flex-direction:column;align-items:center;justify-content:center;gap:1px;border:none;background:none;font-size:9px;font-weight:600;color:#6b7280;cursor:pointer;flex:1;position:relative;">
                    <svg xmlns="http://www.w3.org/2000/svg" style="width:18px;height:18px;" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z"/>
                    </svg>
                    <span id="mob-occ-badge" style="display:none;position:absolute;top:4px;right:calc(50% - 18px);background:#6b7280;color:white;font-size:8px;font-weight:700;line-height:1;padding:2px 4px;border-radius:999px;min-width:14px;text-align:center;"></span>
                    {{ __('Specimens') }}
                </button>
                <div style="width:1px;background:#d1d5db;flex-shrink:0;" class="dark:bg-gray-700"></div>
                <button id="mob-btn-suggest" onclick="mobileToggle('suggest')"
                    style="display:flex;flex-direction:column;align-items:center;justify-content:center;gap:1px;border:none;background:none;font-size:9px;font-weight:600;color:#6b7280;cursor:pointer;flex:1;position:relative;">
                    <span style="position:relative;display:inline-block;">
                        <svg xmlns="http://www.w3.org/2000/svg" style="width:18px;height:18px;" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/>
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/>
                        </svg>
                        <span id="mob-sugg-badge" style="display:none;position:absolute;top:-5px;right:-6px;background:#ef4444;color:white;font-size:8px;font-weight:700;line-height:1;padding:2px 4px;border-radius:999px;min-width:14px;text-align:center;"></span>
                    </span>
                    {{ __('Georef') }}
                </button>
            </div>

            {{-- Right group: Skip | Submit --}}
            <div id="mob-right-bar" style="display:none;align-items:stretch;flex:1;min-width:0;border-left:1px solid #d1d5db;" class="dark:border-gray-700">
                <button id="mob-skip-btn" onclick="mobSkip()"
                    style="display:flex;align-items:center;justify-content:center;border:none;background:none;font-size:11px;font-weight:500;color:#6b7280;cursor:pointer;flex:1;height:100%;">
                    {{ __('Skip') }}
                </button>
                <div style="width:1px;background:#d1d5db;flex-shrink:0;" class="dark:bg-gray-700"></div>
                <button id="mob-submit-btn" onclick="document.getElementById('submit-btn').click()"
                    style="display:flex;align-items:center;justify-content:center;border:none;background:none;font-size:11px;font-weight:700;color:#16a34a;cursor:pointer;flex:1;height:100%;opacity:0.35;" disabled>
                    {{ __('Submit') }}
                </button>
            </div>
        </div>
    </div>{{-- end #mobile-tabs --}}

    <style>
    /* Hidden on desktop, shown on mobile via media query */
    #mobile-tabs { display:none; }
    #mob-locality-bar { display:none; }

    @keyframes mob-marquee {
        0%   { transform: translateX(0); }
        10%  { transform: translateX(0); }
        90%  { transform: translateX(var(--mob-scroll-dist, 0px)); }
        100% { transform: translateX(var(--mob-scroll-dist, 0px)); }
    }
    .mob-marquee-anim {
        animation: mob-marquee 8s ease-in-out infinite alternate;
    }

    @media (max-width: 768px) {
        #mobile-tabs { display:block !important; }
        #mob-locality-bar { display:flex !important; }
        #mob-locality-bar.mob-loc-open #mob-locality-text { -webkit-line-clamp:unset !important; display:block !important; max-height:40vh; overflow-y:auto !important; }
        #mob-locality-bar.mob-loc-open #mob-locality-chevron { transform:translateY(-50%) rotate(180deg); }
        #mob-action-bar.mob-loaded { display:flex !important; }
        #mob-action-bar { display:none; }
        #mob-right-bar.mob-loaded { display:flex !important; }
        #mob-right-bar { display:none; }

        #georef-wrap { flex-direction: column !important; padding-bottom: 52px; }

        /* Everything at the top of the map sits below #mob-locality-bar (fixed at top:48px,
           i.e. wrap-relative 0 — its height lands in --mob-loc-h, kept current from JS).
           History (left) and Help (right) share one row; the search bar goes under both. */
        #map-search-bar-wrap { left: 8px !important; right: 8px !important; top: calc(var(--mob-loc-h, 0px) + 50px) !important; }
        /* Desktop's min(760px, calc(100vw - 620px)) can go negative on narrow viewports —
           force a single, full-width column instead. */
        #nominatim-results { width: 100% !important; max-width: 100% !important; }

        /* shared drawer style for all 3 panels */
        #left-panel, #specimens-panel, #right-panel {
            position: fixed !important;
            bottom: 52px !important;
            left: 0 !important;
            right: 0 !important;
            width: 100% !important;
            border-left: none !important;
            border-right: none !important;
            border-top: 2px solid #e5e7eb !important;
            border-radius: 16px 16px 0 0 !important;
            z-index: 40 !important;
            transform: translateY(100%) !important;
            transition: transform 0.3s cubic-bezier(.4,0,.2,1) !important;
            box-shadow: 0 -4px 24px rgba(0,0,0,0.12) !important;
            pointer-events: none !important;
            display: flex !important;
            flex-direction: column !important;
        }
        #left-panel     { height: 60vh !important; max-height: 60vh !important; }
        #specimens-panel{ height: 65vh !important; max-height: 65vh !important; }
        #right-panel    { height: 85vh !important; max-height: 85vh !important; overflow-y: auto !important; }

        #left-panel.mob-open, #specimens-panel.mob-open, #right-panel.mob-open {
            transform: translateY(0) !important; pointer-events:auto !important;
        }
        #left-panel::before, #specimens-panel::before, #right-panel::before {
            content: '';
            display: block;
            width: 36px; height: 4px;
            background: #d1d5db;
            border-radius: 2px;
            margin: 8px auto 4px;
            flex-shrink: 0;
        }

        #occ-section { flex:1; min-height:0; }

        #map {
            position: fixed !important;
            top: 48px !important;
            left: 0 !important;
            right: 0 !important;
            bottom: 52px !important;
            width: 100% !important;
            height: auto !important;
            z-index: 1 !important;
        }

        #map-loading {
            position: fixed !important;
            top: 48px !important; left: 0 !important; right: 0 !important;
            bottom: 52px !important;
            z-index: 10 !important;
        }

        /* History button — reposition for mobile */
        #georef-wrap > div[style*="left:272px"] {
            left: 8px !important;
            top: calc(var(--mob-loc-h, 0px) + 8px) !important;
        }

        /* Image viewer: on a phone it can't be dragged (mouse-only), and its desktop spot
           (left:284px) is mostly off-screen — make it a near-full-screen sheet, below the
           Help button row so its close button isn't covered, above the bottom bar. */
        #img-viewer {
            position: fixed !important;
            left: 8px !important; right: 8px !important;
            top: calc(48px + var(--mob-loc-h, 0px) + 44px) !important;
            bottom: 60px !important;
            width: auto !important; height: auto !important;
            min-width: 0 !important; min-height: 0 !important;
            z-index: 50 !important;
        }
        #img-resize-handle { display: none !important; }

        /* Help button — same row as the history button, top-right */
        #tut-btn {
            top: calc(var(--mob-loc-h, 0px) + 10px) !important;
        }
    }
    </style>

    @push('scripts')
    <script>
    const APP_URL   = document.querySelector('meta[name="app-url"]').getAttribute('content');
    const CSRF      = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    const THRESHOLD = {{ \App\Models\PlatformSetting::get('validation_threshold', 60) }};
    const IS_AUTH   = {{ auth()->check() ? 'true' : 'false' }};
    const TXT = {
        agree:        "{{ __('Agree') }}",
        disagree:     "{{ __('Disagree') }}",
        loginToVal:   "{{ __('Login to validate') }}",
        previewMap:   "{{ __('Preview on map') }}",
        searching:    "{{ __('Searching...') }}",
        noResults:    "{{ __('No results found.') }}",
        searchFailed: "{{ __('Search failed.') }}",
        osmUnavailable: "{{ __('The OpenStreetMap search is not responding — it may be limiting requests from your connection. Try again in a few minutes.') }}",
        noOcc:        "{{ __('No occurrences found. Try a different country.') }}",
        occurrences:  "{{ __('occurrences') }}",
        validated:    "{{ __('validated') }}",
        suggestions:  "{{ __('suggestions') }}",
        gbifCoordinates: "{{ __('with GBIF coordinates') }}",
        viewGroup:    "{{ __('View group ↗') }}",
        agreed:       "{{ __('Agreed') }}",
        disagreed:    "{{ __('Disagreed') }}",
        noVotesYet:   "{{ __('No votes yet.') }}",
        loadingVotes: "{{ __('Loading votes...') }}",
        loadMore:     "{{ __('Load more') }}",
    };

    // Session history — restored from localStorage on every page load
var sessionHistory = JSON.parse(localStorage.getItem('georef_history') || '[]');
var historyIndex   = parseInt(localStorage.getItem('georef_index') ?? '-1');
if (isNaN(historyIndex) || historyIndex >= sessionHistory.length) historyIndex = sessionHistory.length - 1;

    // ── Map ───────────────────────────────────────────────────────────────────
    let map, marker, circle, radiusHandle, currentGroup = null;
    let _radiusHandleDragging = false;
    var pendingVotes = {};
    var georefMode = 'new'; // 'vote' | 'new'
    var _currentSuggestions = [];
    map = L.map('map', { zoomControl: false }).setView([0, 0], 2);
    const osm           = L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { attribution: '© OpenStreetMap contributors', maxZoom: 19 });
    // Vector basemap via the maplibre-gl-leaflet bridge (script tags in the georef layout),
    // not a plain L.tileLayer — CARTO's raster Voyager tiles started requiring a paid API
    // key (2026-08, unrelated to this platform, affected many unrelated sites at once).
    // OpenFreeMap's "liberty" style is free with no key/request limit and its label layers
    // reference name:latin/name:nonlatin (verified directly in the style JSON), giving the
    // same Latin-preferring place names Voyager did.
    const latinLabels  = L.maplibreGL({ style: 'https://tiles.openfreemap.org/styles/liberty', attribution: '© OpenFreeMap © OpenMapTiles Data from OpenStreetMap' });
    const esriSat       = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', { attribution: 'Tiles © Esri', maxZoom: 19 });
    const esriLabels    = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/Reference/World_Boundaries_and_Places/MapServer/tile/{z}/{y}/{x}', { maxZoom: 19, pane: 'overlayPane' });
    const esriSatLabels = L.layerGroup([esriSat, esriLabels]);
    const esriStreet    = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Street_Map/MapServer/tile/{z}/{y}/{x}', { attribution: 'Tiles © Esri', maxZoom: 19 });
    const esriTopo      = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Topo_Map/MapServer/tile/{z}/{y}/{x}', { attribution: 'Tiles © Esri', maxZoom: 19 });
    osm.addTo(map);
    L.control.layers({ 'OpenStreetMap': osm, 'OpenFreeMap (Latin labels)': latinLabels, 'ESRI Satellite': esriSat, 'ESRI Satellite + Labels': esriSatLabels, 'ESRI Street Map': esriStreet, 'ESRI Topo': esriTopo }, {}, { position: 'bottomleft' }).addTo(map);
    L.control.zoom({ position: 'bottomleft' }).addTo(map);

    // Measure button as a Leaflet control (bottomleft, above layers)
    const MeasureControl = L.Control.extend({
        options: { position: 'bottomleft' },
        onAdd() {
            const btn = L.DomUtil.create('button', '');
            btn.id = 'measure-btn';
            btn.title = '{{ __("Measure distance") }}';
            btn.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" style="width:16px;height:16px;" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="7" width="20" height="10" rx="1"/><line x1="6" y1="7" x2="6" y2="12"/><line x1="10" y1="7" x2="10" y2="11"/><line x1="14" y1="7" x2="14" y2="12"/><line x1="18" y1="7" x2="18" y2="11"/></svg>';
            btn.style.cssText = 'display:flex;align-items:center;padding:5px 7px;background:white;border:2px solid rgba(0,0,0,0.2);border-radius:4px;cursor:pointer;color:#374151;font-family:inherit;';
            L.DomEvent.on(btn, 'click', L.DomEvent.stopPropagation);
            L.DomEvent.on(btn, 'click', toggleMeasure);
            return btn;
        }
    });
    new MeasureControl().addTo(map);
    // Leaflet's built-in .leaflet-dragging class isn't applied to the #map container
    // itself in this Leaflet version (it lands elsewhere in the DOM), so the CSS rule
    // `#map.leaflet-container.leaflet-dragging` never matched and the cursor stayed
    // "pointer" throughout a pan instead of switching to "grabbing". Driving our own
    // class off the map's own dragstart/dragend events is reliable regardless of
    // Leaflet's internal DOM structure.
    map.on('dragstart', () => map.getContainer().classList.add('map-panning'));
    map.on('dragend',   () => map.getContainer().classList.remove('map-panning'));
    map.on('click', e => {
        if (measureMode) return;
        if (georefMode === 'vote') { showVoteModeToast(); return; }
        // The radius handle is a tiny (14px) marker — a fast drag can slip the cursor
        // outside its hit area mid-drag, and the mouseup that follows can still land on
        // the map underneath. Without this guard that mouseup re-places the whole marker
        // (moving the circle's centre) instead of just ending the resize.
        if (_radiusHandleDragging) return;
        placeMarker(e.latlng.lat, e.latlng.lng);
    });

    // ── Radius handle helpers ─────────────────────────────────────────────────
    function getRadiusHandleLatLng(centerLatLng, radiusM) {
        // Place handle due East of centre
        const earthR = 6378137;
        const dLng = (radiusM / (earthR * Math.cos(centerLatLng.lat * Math.PI / 180))) * (180 / Math.PI);
        return L.latLng(centerLatLng.lat, centerLatLng.lng + dLng);
    }

    function updateRadiusHandle() {
        if (!circle || !radiusHandle) return;
        radiusHandle.setLatLng(getRadiusHandleLatLng(circle.getLatLng(), circle.getRadius()));
    }

    function setUncertainty(v) {
        v = Math.max(1, Math.round(v));
        document.getElementById('uncertainty-input').value = v;
        // Grow the slider's max instead of clamping the value down to it — a static
        // max="500000" meant the slider thumb could never move past 500km even when the
        // (unbounded) number input held a larger value, since every sync here reset the
        // slider back to min(v, 500000).
        const slider = document.getElementById('uncertainty-slider');
        if (v > +slider.max) slider.max = v;
        slider.value = v;
        document.getElementById('uncertainty-display').textContent = v.toLocaleString() + 'm (' + milesStr(v) + ')';
        if (circle) { circle.setRadius(v); updateRadiusHandle(); }
    }

    function placeMarker(lat, lng) {
        const unc = parseInt(document.getElementById('uncertainty-input').value) || 1000;
        if (marker) { map.removeLayer(marker); marker = null; }
        if (circle) { map.removeLayer(circle); circle = null; }
        if (radiusHandle) { map.removeLayer(radiusHandle); radiusHandle = null; }

        const logoIcon = L.icon({
            iconUrl: '{{ asset('images/logo.png') }}',
            iconSize: [40, 40],
            iconAnchor: [20, 40],
            popupAnchor: [0, -40],
        });
        marker = L.marker([lat, lng], { draggable: true, icon: logoIcon }).addTo(map);
        circle = L.circle([lat, lng], { radius: unc, color: '#16a34a', fillColor: '#16a34a', fillOpacity: 0.15, weight: 2 }).addTo(map);

        // Radius drag handle — white circle on the East edge of the circle
        const handleIcon = L.divIcon({
            className: '',
            html: '<div style="width:14px;height:14px;border-radius:50%;background:white;border:2px solid #16a34a;box-shadow:0 1px 4px rgba(0,0,0,0.3);cursor:ew-resize;"></div>',
            iconSize: [14, 14],
            iconAnchor: [7, 7],
        });
        radiusHandle = L.marker(getRadiusHandleLatLng(L.latLng(lat, lng), unc), {
            icon: handleIcon,
            draggable: true,
            zIndexOffset: 1000,
        }).addTo(map);

        radiusHandle.on('dragstart', () => {
            _radiusHandleDragging = true;
            document.body.classList.add('resizing-radius');
        });
        radiusHandle.on('drag', e => {
            const center = circle.getLatLng();
            const handle = e.target.getLatLng();
            const newRadius = Math.round(center.distanceTo(handle));
            setUncertainty(newRadius);
        });
        radiusHandle.on('dragend', () => {
            updateRadiusHandle(); // snap handle to East
            document.body.classList.remove('resizing-radius');
            // Deferred so the map's own 'click' (which fires after 'dragend' for the
            // same mouseup when the cursor ends up off the handle) still sees the guard.
            setTimeout(() => { _radiusHandleDragging = false; }, 0);
        });

        document.getElementById('lat-input').value = lat.toFixed(7);
        document.getElementById('lng-input').value = lng.toFixed(7);
        const uncSlider = document.getElementById('uncertainty-slider');
        if (unc > +uncSlider.max) uncSlider.max = unc;
        uncSlider.value = unc;
        document.getElementById('uncertainty-display').textContent = unc.toLocaleString() + 'm (' + milesStr(unc) + ')';
        updateSubmitBtn();
        var ms = document.getElementById('mob-submit-btn'); if(ms){ms.disabled=false;ms.style.opacity='1';}

        marker.on('drag', e => {
            const p = e.target.getLatLng();
            circle.setLatLng(p);
            updateRadiusHandle();
            document.getElementById('lat-input').value = p.lat.toFixed(7);
            document.getElementById('lng-input').value = p.lng.toFixed(7);
        });
    }

    function syncMarkerFromInputs() {
        var lat = parseFloat(document.getElementById('lat-input').value);
        var lng = parseFloat(document.getElementById('lng-input').value);
        if (!isNaN(lat) && !isNaN(lng) && lat >= -90 && lat <= 90 && lng >= -180 && lng <= 180) {
            placeMarker(lat, lng);
            map.flyTo([lat, lng], map.getZoom() < 8 ? 8 : map.getZoom());
        }
    }
    ['lat-input','lng-input'].forEach(function(id) {
        var el = document.getElementById(id);
        el.addEventListener('blur', syncMarkerFromInputs);
        el.addEventListener('keydown', function(e) { if (e.key === 'Enter') syncMarkerFromInputs(); });
    });

    document.getElementById('uncertainty-input').addEventListener('input', function() {
        setUncertainty(parseInt(this.value) || 1000);
    });
    document.getElementById('uncertainty-slider').addEventListener('input', function() {
        setUncertainty(parseInt(this.value));
    });

    // ── Distance measurement tool ─────────────────────────────────────────────
    let measureMode = false, measurePoints = [], measureLines = [], measureMarkers = [], measureLabel = null;

    function milesStr(m) {
        return (m / 1609.344).toFixed(2) + ' mi';
    }

    function formatDist(m) {
        return (m >= 1000 ? (m/1000).toFixed(2) + ' km' : Math.round(m) + ' m') + ' (' + milesStr(m) + ')';
    }

    function updateMeasureLabel() {
        if (!measurePoints.length) return;
        let total = 0;
        for (let i = 1; i < measurePoints.length; i++) total += measurePoints[i-1].distanceTo(measurePoints[i]);
        const last = measurePoints[measurePoints.length - 1];
        if (measureLabel) map.removeLayer(measureLabel);
        measureLabel = L.tooltip({ permanent: true, direction: 'top', className: 'measure-tooltip' })
            .setLatLng(last)
            .setContent('<b>' + formatDist(total) + '</b>')
            .addTo(map);
    }

    function clearMeasure() {
        measurePoints = [];
        measureLines.forEach(l => map.removeLayer(l)); measureLines = [];
        measureMarkers.forEach(m => map.removeLayer(m)); measureMarkers = [];
        if (measureLabel) { map.removeLayer(measureLabel); measureLabel = null; }
    }

    function toggleMeasure() {
        measureMode = !measureMode;
        const btn = document.getElementById('measure-btn');
        if (measureMode) {
            btn.style.background = '#16a34a';
            btn.style.color = 'white';
            map.getContainer().style.cursor = 'crosshair';
            clearMeasure();
        } else {
            btn.style.background = 'white';
            btn.style.color = '#374151';
            map.getContainer().style.cursor = '';
            clearMeasure();
        }
    }

    map.on('click', e => {
        if (!measureMode) return;
        const latlng = e.latlng;
        // Small dot at each click
        const dot = L.circleMarker(latlng, { radius: 4, color: '#f59e0b', fillColor: '#f59e0b', fillOpacity: 1, weight: 2 }).addTo(map);
        measureMarkers.push(dot);
        if (measurePoints.length > 0) {
            const line = L.polyline([measurePoints[measurePoints.length-1], latlng], { color: '#f59e0b', weight: 2, dashArray: '6' }).addTo(map);
            measureLines.push(line);
        }
        measurePoints.push(latlng);
        updateMeasureLabel();
    });

    // ── Image viewer ──────────────────────────────────────────────────────────
    let imgScale = 1, imgX = 0, imgY = 0, isPanning = false, panStartX, panStartY, imgMinScale = 0.2;
    const imgViewer = document.getElementById('img-viewer');
    const imgEl     = document.getElementById('img-viewer-img');
    const panArea   = document.getElementById('img-pan-area');
    const zoomLabel = document.getElementById('img-zoom-label');

    function applyImgTransform() { imgEl.style.transform = 'translate('+imgX+'px,'+imgY+'px) scale('+imgScale+')'; zoomLabel.textContent = Math.round(imgScale*100)+'%'; }
    function resetImgZoom() { imgScale=1; imgX=0; imgY=0; applyImgTransform(); }
    function zoomImg(d) { imgScale=Math.max(imgMinScale,Math.min(8,imgScale+d)); applyImgTransform(); }

    panArea.addEventListener('mousedown', e => { if(e.button!==0)return; isPanning=true; panStartX=e.clientX-imgX; panStartY=e.clientY-imgY; panArea.style.cursor='grabbing'; e.preventDefault(); });
    window.addEventListener('mousemove', e => { if(!isPanning)return; imgX=e.clientX-panStartX; imgY=e.clientY-panStartY; applyImgTransform(); });
    window.addEventListener('mouseup', () => { isPanning=false; panArea.style.cursor='grab'; });
    panArea.addEventListener('wheel', e => {
        e.preventDefault();
        const d = e.deltaY < 0 ? 0.15 : -0.15;
        const rect = panArea.getBoundingClientRect();
        // Mouse position relative to the pan area
        const mx = e.clientX - rect.left;
        const my = e.clientY - rect.top;
        // Adjust pan so zoom pivots on the mouse point
        const prevScale = imgScale;
        imgScale = Math.max(imgMinScale, Math.min(8, imgScale + d));
        const factor = imgScale / prevScale;
        imgX = mx - factor * (mx - imgX);
        imgY = my - factor * (my - imgY);
        applyImgTransform();
    }, { passive: false });

    // Touch: one finger pans, two fingers pinch-zoom around their midpoint (the mouse
    // handlers above never fire for touch drags, so on a phone the image could not be moved).
    (function () {
        let panFrom = null, pinch = null;
        const dist = (a, b) => Math.hypot(a.clientX - b.clientX, a.clientY - b.clientY);
        panArea.addEventListener('touchstart', e => {
            if (e.touches.length === 1) { panFrom = { x: e.touches[0].clientX - imgX, y: e.touches[0].clientY - imgY }; pinch = null; }
            else if (e.touches.length === 2) { pinch = { d: dist(e.touches[0], e.touches[1]), s: imgScale }; panFrom = null; }
        }, { passive: true });
        panArea.addEventListener('touchmove', e => {
            if (pinch && e.touches.length === 2) {
                e.preventDefault();
                const rect = panArea.getBoundingClientRect();
                const mx = (e.touches[0].clientX + e.touches[1].clientX) / 2 - rect.left;
                const my = (e.touches[0].clientY + e.touches[1].clientY) / 2 - rect.top;
                const prev = imgScale;
                imgScale = Math.max(imgMinScale, Math.min(8, pinch.s * dist(e.touches[0], e.touches[1]) / pinch.d));
                const f = imgScale / prev;
                imgX = mx - f * (mx - imgX);
                imgY = my - f * (my - imgY);
                applyImgTransform();
            } else if (panFrom && e.touches.length === 1) {
                e.preventDefault();
                imgX = e.touches[0].clientX - panFrom.x;
                imgY = e.touches[0].clientY - panFrom.y;
                applyImgTransform();
            }
        }, { passive: false });
        panArea.addEventListener('touchend', e => {
            if (e.touches.length === 1) { panFrom = { x: e.touches[0].clientX - imgX, y: e.touches[0].clientY - imgY }; pinch = null; }
            else if (e.touches.length === 0) { panFrom = null; pinch = null; }
        });
    })();

    // On a phone, centre the image in the (now near-full-screen) viewer and shrink it if it
    // is taller than the pan area. Sizes are the laid-out ones (offsetWidth/Height — Tailwind's
    // max-width:100% already fits the width), not the natural pixel size. Desktop keeps its start.
    imgEl.addEventListener('load', () => {
        if (window.innerWidth > 768 || !imgEl.offsetWidth) return;
        const s = Math.min(panArea.clientWidth / imgEl.offsetWidth, panArea.clientHeight / imgEl.offsetHeight, 1);
        imgMinScale = Math.min(0.2, s);
        imgScale = s;
        imgX = (panArea.clientWidth - imgEl.offsetWidth * s) / 2;
        imgY = (panArea.clientHeight - imgEl.offsetHeight * s) / 2;
        applyImgTransform();
    });

    async function resolveImageUrl(url) {
        if (url && (url.includes('/manifest') || url.includes('manifest.json') || url.includes('iiif'))) {
            try {
                // Fetch via server-side proxy to avoid CORS issues
                const proxyUrl = '{{ route("georef.iiif-proxy") }}?url=' + encodeURIComponent(url);
                const m = await (await fetch(proxyUrl)).json();
                // IIIF Presentation API 2.x
                const imgRes = m.sequences?.[0]?.canvases?.[0]?.images?.[0]?.resource;
                if (imgRes) {
                    const sid = imgRes.service?.['@id'] || imgRes.service?.id;
                    if (sid) return sid + '/full/max/0/default.jpg';
                    if (imgRes['@id'] || imgRes.id) return imgRes['@id'] || imgRes.id;
                }
                // IIIF Presentation API 3.x
                const body = m.items?.[0]?.items?.[0]?.items?.[0]?.body;
                if (body?.id) return body.id;
                if (body?.service?.[0]?.['@id']) return body.service[0]['@id'] + '/full/max/0/default.jpg';
            } catch(e) {}
            return null;
        }
        return url;
    }
    // Used to proxy through GBIF's image cache/resizer (api.gbif.org/v1/image/unsafe/...)
    // for the small row thumbnails, but that endpoint now rejects unsigned requests with
    // "Image cache requests must be signed or use the occurrence API" — every thumbnail was
    // guaranteed a failed request before falling back to the original URL (see the onerror
    // handler on the <img> itself). Not worth signing requests for a 28px thumbnail — just
    // go straight to the original.
    function gbifThumbUrl(originalUrl, size) {
        return originalUrl;
    }
    async function openImgViewer(rawUrl, title, link) {
        document.getElementById('img-viewer-title').textContent = title||'';
        document.getElementById('img-viewer-link').href = link||rawUrl;
        imgEl.src=''; imgMinScale=0.2; resetImgZoom(); imgViewer.style.display='flex';
        const resolved = await resolveImageUrl(rawUrl);
        if (resolved) { imgEl.src=resolved; } else { window.open(link||rawUrl,'_blank'); imgViewer.style.display='none'; }
    }
    function closeImgViewer() { imgViewer.style.display='none'; imgEl.src=''; }

    (function() {
        const bar=document.getElementById('img-viewer-bar'); let drag=false,dx,dy;
        bar.addEventListener('mousedown', e=>{ drag=true; const r=imgViewer.getBoundingClientRect(); dx=e.clientX-r.left; dy=e.clientY-r.top; e.preventDefault(); });
        window.addEventListener('mousemove', e=>{ if(!drag)return; imgViewer.style.left=(e.clientX-dx)+'px'; imgViewer.style.top=(e.clientY-dy)+'px'; });
        window.addEventListener('mouseup', ()=>{ drag=false; });
    })();
    (function() {
        const h=document.getElementById('img-resize-handle'); let res=false,sx,sy,sw,sh;
        h.addEventListener('mousedown', e=>{ res=true; sx=e.clientX; sy=e.clientY; sw=imgViewer.offsetWidth; sh=imgViewer.offsetHeight; e.preventDefault(); });
        window.addEventListener('mousemove', e=>{ if(!res)return; imgViewer.style.width=Math.max(200,sw+e.clientX-sx)+'px'; imgViewer.style.height=Math.max(150,sh+e.clientY-sy)+'px'; });
        window.addEventListener('mouseup', ()=>{ res=false; });
    })();

    // ── Occ popup drag & resize ───────────────────────────────────────────────
    (function(){
        const win = document.getElementById('occ-popup');
        const bar = document.getElementById('occ-popup-bar');
        const rh  = document.getElementById('occ-popup-resize');
        let drag=false,dx,dy,res=false,sx,sy,sw,sh;
        bar.addEventListener('mousedown', e=>{ drag=true; dx=e.clientX-win.offsetLeft; dy=e.clientY-win.offsetTop; e.preventDefault(); });
        rh.addEventListener('mousedown',  e=>{ res=true; sx=e.clientX; sy=e.clientY; sw=win.offsetWidth; sh=win.offsetHeight; e.preventDefault(); });
        window.addEventListener('mousemove', e=>{
            if(drag){ win.style.left=Math.max(0,e.clientX-dx)+'px'; win.style.top=Math.max(0,e.clientY-dy)+'px'; win.style.right='auto'; }
            if(res){ win.style.width=Math.max(220,sw+e.clientX-sx)+'px'; win.style.height=Math.max(180,sh+e.clientY-sy)+'px'; }
        });
        window.addEventListener('mouseup', ()=>{ drag=false; res=false; });
    })();

    // Position `popup` right below `avoid` if `avoid` is currently visible, so the two
    // draggable windows don't default to stacking exactly on top of each other. Only
    // applied when opening — doesn't fight the user once they've dragged either one.
    function openPopupAvoidingOverlap(popup, avoid) {
        // On narrow viewports a fixed "right: 340px" pushes a 320px-wide popup mostly
        // (or entirely) off-screen to the left. Clamp so it always stays on-screen.
        const popupWidth = parseInt(popup.style.width, 10) || popup.offsetWidth || 320;
        const maxRight = Math.max(8, window.innerWidth - popupWidth - 8);
        const clampRight = (px) => Math.min(px, maxRight) + 'px';

        const avoidVisible = avoid && getComputedStyle(avoid).display !== 'none';
        if (avoidVisible) {
            const rect = avoid.getBoundingClientRect();
            const parentRect = avoid.offsetParent.getBoundingClientRect();
            popup.style.top = Math.round(rect.bottom - parentRect.top + 12) + 'px';
            popup.style.right = clampRight((avoid.style.right && avoid.style.right !== 'auto') ? parseInt(avoid.style.right, 10) : 340);
            popup.style.left = 'auto';
        } else {
            popup.style.top = '60px';
            popup.style.right = clampRight(340);
            popup.style.left = 'auto';
        }
        popup.style.display = 'flex';
    }

    // ── System suggestions (already-georeferenced matches) ──────────────────────
    let _sysSuggResults = [];
    let _sysSuggQuery = '';
    function onSysSuggMineChange() {
        if (_sysSuggQuery) loadSystemSuggestions(_sysSuggQuery);
    }
    function renderSystemSuggestionCard(r, i) {
        const lat = parseFloat(r.lat), lon = parseFloat(r.lon);
        const uncM = r.uncertainty_m ? Math.round(r.uncertainty_m) : 0;
        const sourceLabel = r.source==='gbif'
            ? TXT.gbifCoordinates
            : r.suggestion_count+' '+TXT.suggestions+(r.validated_count>0?' ('+r.validated_count+' '+TXT.validated+')':'');
        // Hide "Use this" if coordinates match any existing suggestion in the current group
        const sameAsExisting = _currentSuggestions.some(function(cs) {
            return Math.abs(parseFloat(cs.decimal_latitude)  - lat) < 0.0001
                && Math.abs(parseFloat(cs.decimal_longitude) - lon) < 0.0001;
        });
        const remarksHtml = r.remarks
            ? '<span class="remarks-btn" data-remarks="'+escHtml(r.remarks).replace(/'/g,'&#39;')+'" style="cursor:pointer;font-size:9px;font-weight:600;padding:1px 5px;border-radius:3px;background:#fef3c7;color:#92400e;border:1px solid #fcd34d;white-space:nowrap;flex-shrink:0;">remarks</span>'
            : '';
        return '<div style="border:1px solid #bbf7d0;border-radius:6px;padding:6px 8px;background:#f0fdf4;margin-bottom:4px;">'
            + '<div style="display:flex;align-items:flex-start;gap:6px;">'
            + '<span>📍</span>'
            + '<div style="min-width:0;flex:1;">'
            + '<span style="font-size:10px;font-weight:600;color:#16a34a;word-break:break-word">'+escHtml(r.display_name)+'</span>'
            + '<div style="font-size:10px;color:#6b7280;margin-top:1px;display:flex;align-items:center;gap:6px;">'
            + sourceLabel
            + '<a href="'+APP_URL+'/georef?group='+r.locality_group_id+'" target="_blank" rel="noopener" style="margin-left:auto;color:#2563eb;flex-shrink:0;">'+TXT.viewGroup+'</a>'
            + '</div></div></div>'
            + '<div class="sugg-card" style="font-size:11px;border-radius:6px;padding:8px;margin-top:4px;">'
            + '<div style="display:flex;justify-content:space-between">'
            + '<span class="dark-text" style="font-weight:500">'+lat.toFixed(5)+', '+lon.toFixed(5)+'</span>'
            + '<span style="color:#9ca3af">±'+uncM+'m</span>'
            + '</div>'
            + (remarksHtml ? '<div style="margin-top:4px;">'+remarksHtml+'</div>' : '')
            + '<div style="display:flex;justify-content:flex-end;margin-top:4px;">'
            + '<button onclick="openGroupOccPopup('+r.locality_group_id+','+r.occurrence_count+',true)" style="font-size:10px;color:#3b82f6;background:none;border:none;cursor:pointer;padding:0;">'+r.occurrence_count+' '+TXT.occurrences+' · {{ __("see list") }} ↗</button>'
            + '</div>'
            + '<div style="display:flex;gap:8px;margin-top:6px;align-items:center;">'
            + '<button onclick="previewSuggestion('+lat+','+lon+','+uncM+')" style="color:#3b82f6;background:none;border:none;cursor:pointer;font-size:10px;padding:0">'+TXT.previewMap+'</button>'
            + (sameAsExisting ? '' : '<button onclick="useSystemSuggestion('+i+')" class="use-similar-btn" style="font-size:10px;font-weight:600;padding:2px 8px;border-radius:4px;cursor:pointer;">Use this</button>')
            + '</div>'
            + '</div>'
            + '</div>';
    }
    function renderSystemSuggestionList(hasMore) {
        var html = _sysSuggResults.map(renderSystemSuggestionCard).join('');
        if (hasMore) {
            html += '<button onclick="loadMoreSystemSuggestions()" style="width:100%;font-size:11px;padding:6px;border-radius:6px;border:1px solid #e5e7eb;color:#6b7280;background:white;cursor:pointer;margin-top:2px;">'+TXT.loadMore+'</button>';
        }
        setSectionVisible('georef', true);
        showLocalitySearchResults();
        var list = document.getElementById('sys-sugg-list');
        list.innerHTML = html;
        list.querySelectorAll('.remarks-btn').forEach(function(btn) {
            btn.addEventListener('click', function(e) {
                e.stopPropagation();
                var existing = document.getElementById('remarks-popup');
                if (existing) existing.remove();
                var popup = document.createElement('div');
                popup.id = 'remarks-popup';
                popup.style.cssText = 'position:fixed;z-index:9999;background:#fffbeb;border:1px solid #fcd34d;border-radius:6px;padding:8px 10px;font-size:11px;color:#78350f;max-width:240px;box-shadow:0 4px 12px rgba(0,0,0,0.15);line-height:1.5;';
                popup.textContent = btn.dataset.remarks;
                document.body.appendChild(popup);
                var r = btn.getBoundingClientRect();
                popup.style.left = Math.min(r.left, window.innerWidth - popup.offsetWidth - 8) + 'px';
                popup.style.top  = (r.bottom + 4) + 'px';
                var close = function(){ popup.remove(); document.removeEventListener('click', close); };
                setTimeout(function(){ document.addEventListener('click', close); }, 0);
            });
        });
    }
    async function loadSystemSuggestions(query, silent) {
        if (!query) return;
        const token = _localitySearchToken;
        _sysSuggQuery = query;
        _sysSuggResults = [];
        if (!silent) {
            setSectionVisible('georef', true);
            document.getElementById('sys-sugg-list').innerHTML = '<p style="color:#9ca3af;padding:4px">'+TXT.searching+'</p>';
            showLocalitySearchResults();
        }
        try {
            const excludeId = currentGroup ? currentGroup.id : '';
            const mineEl = document.getElementById('sys-sugg-mine');
            const mine = mineEl && mineEl.checked ? '&mine=1' : '';
            const data = await (await fetch(APP_URL+'/georef/search-georeferenced-localities?q='+encodeURIComponent(query)+'&exclude_group_id='+excludeId+mine)).json();
            if (token !== _localitySearchToken) return; // a newer search/close superseded this one
            _sysSuggResults = data.results;
            if (!data.results.length) {
                if (!silent) { document.getElementById('sys-sugg-list').innerHTML='<p style="color:#9ca3af;padding:4px">'+TXT.noResults+'</p>'; setSectionVisible('georef', true); }
                else { setSectionVisible('georef', false); }
                return;
            }
            renderSystemSuggestionList(data.has_more);
        } catch(e) {
            if (token !== _localitySearchToken) return;
            setSectionVisible('georef', true);
            document.getElementById('sys-sugg-list').innerHTML='<p style="color:#ef4444;padding:4px">'+TXT.searchFailed+'</p>';
        }
    }
    async function loadMoreSystemSuggestions() {
        if (!_sysSuggQuery) return;
        const token = _localitySearchToken;
        try {
            const excludeId = currentGroup ? currentGroup.id : '';
            const mineEl = document.getElementById('sys-sugg-mine');
            const mine = mineEl && mineEl.checked ? '&mine=1' : '';
            const data = await (await fetch(APP_URL+'/georef/search-georeferenced-localities?q='+encodeURIComponent(_sysSuggQuery)+'&exclude_group_id='+excludeId+'&offset='+_sysSuggResults.length+mine)).json();
            if (token !== _localitySearchToken) return;
            _sysSuggResults = _sysSuggResults.concat(data.results);
            renderSystemSuggestionList(data.has_more);
        } catch(e) { /* keep existing list on failure */ }
    }
    function useSystemSuggestion(index) {
        const r = _sysSuggResults[index];
        if (!r) return;
        const lat = parseFloat(r.lat), lng = parseFloat(r.lon);
        placeMarker(lat, lng);
        if (r.uncertainty_m) {
            const uncInput = document.getElementById('uncertainty-input');
            if (uncInput) { uncInput.value = Math.round(r.uncertainty_m); uncInput.dispatchEvent(new Event('input')); }
        }
        const remarksInput = document.getElementById('remarks-input');
        if (remarksInput && r.remarks) remarksInput.value = r.remarks;
        if (georefMode !== 'new') {
            const modeBtn = document.getElementById('mode-toggle-btn');
            if (modeBtn) modeBtn.click();
        }
        updateSubmitBtn();
        const formWrap = document.querySelector('.p-4.overflow-y-auto');
        if (formWrap) formWrap.scrollIntoView({behavior:'smooth',block:'nearest'});
    }

    // ── Nominatim ─────────────────────────────────────────────────────────────
function buildLocalityString(g) {
    const loc = g.verbatim_locality || '';
    const mun = g.municipality || '';
    const cty = g.county || '';
    const parts = [];
    if (loc) parts.push(loc);
    // Add administrative fields only if their text isn't already present in the locality
    const locLower = loc.toLowerCase();
    if (mun && !locLower.includes(mun.toLowerCase())) parts.push(mun);
    if (cty && !locLower.includes(cty.toLowerCase())) parts.push(cty);
    return parts.join(', ');
}
    // Unified locality search: one query, two independent sections (already-georeferenced
    // localities on this platform, and OpenStreetMap/Nominatim places) shown side by side
    // in the same dropdown. Results stay visible after a pick — with several ambiguous
    // hits, users need to click through a few before knowing which is right — so the
    // panel (and the pins dropped on the map for every Nominatim hit) only clears on a
    // new search or an explicit close.
    // Incremented on every close/new-search "epoch" — async handlers capture the value
    // at their start and discard their response if it no longer matches, so a slow
    // request for a locality the user already navigated away from can't clobber the
    // panel with stale results (e.g. an old Tasmania search resolving after the group
    // changed to Angers).
    let _localitySearchToken = 0;

    // 'both' | 'georef' | 'osm' — which section(s) the user wants to see. Remembered
    // across sessions so the choice doesn't reset on every page load.
    let _localityResultsFilter = ['both', 'georef', 'osm'].includes(localStorage.getItem('georef_locality_filter'))
        ? localStorage.getItem('georef_locality_filter') : 'both';
    let _sysSuggSectionWanted = false;
    let _osmSectionWanted = false;

    function setSectionVisible(section, wanted) {
        if (section === 'georef') _sysSuggSectionWanted = wanted;
        if (section === 'osm') _osmSectionWanted = wanted;
        applyLocalityResultsVisibility();
    }

    function applyLocalityResultsVisibility() {
        document.getElementById('sys-sugg-section').style.display =
            (_sysSuggSectionWanted && _localityResultsFilter !== 'osm') ? '' : 'none';
        document.getElementById('osm-results-section').style.display =
            (_osmSectionWanted && _localityResultsFilter !== 'georef') ? '' : 'none';
    }

    function setLocalityResultsFilter(mode) {
        _localityResultsFilter = mode;
        localStorage.setItem('georef_locality_filter', mode);
        applyLocalityResultsVisibility();
        ['both', 'georef', 'osm'].forEach(m => {
            var btn = document.getElementById('locality-filter-' + m);
            var active = m === mode;
            btn.style.background = active ? '#16a34a' : 'transparent';
            btn.style.color = active ? 'white' : '#6b7280';
            btn.style.fontWeight = active ? '600' : '400';
        });
    }
    // Reflect the restored preference in the buttons — the markup defaults to "Both"
    // active since Blade has no access to localStorage at render time.
    setLocalityResultsFilter(_localityResultsFilter);

    function showLocalitySearchResults() {
        document.getElementById('nominatim-results').style.display = '';
    }

    function closeLocalitySearchResults() {
        _localitySearchToken++;
        document.getElementById('nominatim-results').style.display = 'none';
        document.getElementById('sys-sugg-list').innerHTML = '';
        document.getElementById('osm-results-list').innerHTML = '';
        setSectionVisible('georef', false);
        setSectionVisible('osm', false);
        window._nominatimResults = [];
        (window._nominatimResultMarkers || []).forEach(m => map.removeLayer(m));
        window._nominatimResultMarkers = [];
        _nominatimHasMore = false;
    }

    function searchLocality(query) {
        if (!query) return;
        closeLocalitySearchResults();
        loadSystemSuggestions(query, false);
        searchNominatim(query);
    }

    const NOMINATIM_PAGE_SIZE = 15;
    let _nominatimQuery = '';
    // Nominatim doesn't report a total count — treat a full page as a signal there may
    // be more, and stop offering "load more" once a page comes back short.
    let _nominatimHasMore = false;

    function renderNominatimResultsList(selectedIndex) {
        var results = window._nominatimResults || [];
        var itemsHtml = results.map((r, i) =>
            '<button onclick="applyNominatimResult('+i+')" style="display:block;width:100%;text-align:left;font-size:11px;padding:5px;border-radius:4px;border:1px solid '+(i===selectedIndex?'#16a34a':'#e5e7eb')+';margin-bottom:2px;background:'+(i===selectedIndex?'#f0fdf4':'white')+';cursor:pointer" onmouseover="this.style.background=\'#f0fdf4\'" onmouseout="this.style.background=\''+(i===selectedIndex?'#f0fdf4':'white')+'\'">'+
            '<span title="'+r.display_name.replace(/"/g, '&quot;')+'" style="font-weight:500;display:block;white-space:normal;overflow-wrap:break-word">'+(i===selectedIndex?'✓ ':'')+r.display_name+'</span>'+
            '<span style="color:#9ca3af">'+r.type+' · '+parseFloat(r.lat).toFixed(4)+', '+parseFloat(r.lon).toFixed(4)+'</span></button>'
        ).join('');
        if (_nominatimHasMore) {
            itemsHtml += '<button onclick="loadMoreNominatimResults()" style="width:100%;font-size:11px;padding:6px;border-radius:6px;border:1px solid #e5e7eb;color:#6b7280;background:white;cursor:pointer;margin-top:2px;">'+TXT.loadMore+'</button>';
        }
        setSectionVisible('osm', true);
        document.getElementById('osm-results-list').innerHTML = itemsHtml;
        showLocalitySearchResults();
    }

    function addNominatimMarkers(results, startIndex) {
        (window._nominatimResultMarkers || []).push(...results.map((r, i) => {
            var lat = parseFloat(r.lat), lon = parseFloat(r.lon);
            return L.circleMarker([lat, lon], {radius: 6, color: '#16a34a', weight: 2, fillColor: '#fff', fillOpacity: 0.9})
                .bindTooltip(r.display_name, {direction: 'top'})
                .on('click', () => applyNominatimResult(startIndex + i))
                .addTo(map);
        }));
    }

    async function searchNominatim(query) {
        if (!query) return;
        const token = _localitySearchToken;
        _nominatimQuery = query;
        _nominatimHasMore = false;
        (window._nominatimResultMarkers || []).forEach(m => map.removeLayer(m));
        window._nominatimResultMarkers = [];
        window._nominatimResults = [];
        setSectionVisible('osm', true);
        document.getElementById('osm-results-list').innerHTML = '<p style="font-size:11px;color:#9ca3af;padding:4px">'+TXT.searching+'</p>';
        showLocalitySearchResults();
        try {
            const results = await (await fetch('https://nominatim.openstreetmap.org/search?q='+encodeURIComponent(query)+'&format=json&polygon_geojson=1&limit='+NOMINATIM_PAGE_SIZE, { headers: {'Accept-Language':'en'} })).json();
            if (token !== _localitySearchToken) return; // a newer search/close superseded this one
            if (!results.length) { document.getElementById('osm-results-list').innerHTML='<p style="font-size:11px;color:#9ca3af;padding:4px">'+TXT.noResults+'</p>'; return; }
            window._nominatimResults = results;
            _nominatimHasMore = results.length >= NOMINATIM_PAGE_SIZE;
            // Drop a marker for every hit so they can be compared on the map at a glance,
            // not just one at a time.
            addNominatimMarkers(results, 0);
            renderNominatimResultsList(null);
        } catch(e) {
            if (token !== _localitySearchToken) return;
            // A throttled request (HTTP 429) comes back without CORS headers, so the browser
            // reports it exactly like a network failure — the status can't be told apart here.
            document.getElementById('osm-results-list').innerHTML='<p style="font-size:11px;color:#ef4444;padding:4px">'+TXT.osmUnavailable+'</p>';
        }
    }

    async function loadMoreNominatimResults() {
        if (!_nominatimQuery) return;
        const token = _localitySearchToken;
        const excludeIds = (window._nominatimResults || []).map(r => r.place_id).filter(Boolean).join(',');
        try {
            const results = await (await fetch('https://nominatim.openstreetmap.org/search?q='+encodeURIComponent(_nominatimQuery)+'&format=json&polygon_geojson=1&limit='+NOMINATIM_PAGE_SIZE+(excludeIds ? '&exclude_place_ids='+excludeIds : ''), { headers: {'Accept-Language':'en'} })).json();
            if (token !== _localitySearchToken) return;
            _nominatimHasMore = results.length >= NOMINATIM_PAGE_SIZE;
            if (results.length) {
                addNominatimMarkers(results, (window._nominatimResults || []).length);
                window._nominatimResults = (window._nominatimResults || []).concat(results);
            }
            renderNominatimResultsList(null);
        } catch(e) { /* keep existing list on failure */ }
    }
    function applyNominatimResult(index) {
        const r=window._nominatimResults[index], lat=parseFloat(r.lat), lon=parseFloat(r.lon);
        if (r.geojson && (r.geojson.type==='Polygon'||r.geojson.type==='MultiPolygon')) {
            if (window._nominatimPolygon) map.removeLayer(window._nominatimPolygon);
            window._nominatimPolygon=L.geoJSON(r.geojson,{style:{color:'#16a34a',weight:2,fillOpacity:0.05}}).addTo(map);
            const bounds=window._nominatimPolygon.getBounds();
            // collect all vertices
            const verts=[]; function cv(c){if(Array.isArray(c[0]))c.forEach(x=>cv(x));else verts.push(c);}
            if(r.geojson.type==='Polygon') r.geojson.coordinates.forEach(rng=>cv(rng));
            else r.geojson.coordinates.forEach(poly=>poly.forEach(rng=>cv(rng)));
            // project to local Cartesian metres (flat-earth ok for locality scale)
            const bc=bounds.getCenter(), RE=6371000, cosLat=Math.cos(bc.lat*Math.PI/180);
            const pts=verts.map(([vLon,vLat])=>({x:(vLon-bc.lng)*Math.PI/180*RE*cosLat, y:(vLat-bc.lat)*Math.PI/180*RE}));
            // minimum enclosing circle – Welzl algorithm
            function _d2(a,b){return(a.x-b.x)**2+(a.y-b.y)**2;}
            function _c2(a,b){return{x:(a.x+b.x)/2,y:(a.y+b.y)/2,r2:_d2(a,b)/4};}
            function _c3(a,b,c){
                const ax=b.x-a.x,ay=b.y-a.y,bx=c.x-a.x,by=c.y-a.y,D=2*(ax*by-ay*bx);
                if(Math.abs(D)<1e-10)return _c2(a,b);
                const ux=(by*(ax*ax+ay*ay)-ay*(bx*bx+by*by))/D;
                const uy=(ax*(bx*bx+by*by)-bx*(ax*ax+ay*ay))/D;
                return{x:a.x+ux,y:a.y+uy,r2:ux*ux+uy*uy};
            }
            function _inC(c,p){return _d2(c,p)<=c.r2*(1+1e-10);}
            function welzl(P,R){
                if(!P.length||R.length===3){
                    if(!R.length)return{x:0,y:0,r2:0};
                    if(R.length===1)return{x:R[0].x,y:R[0].y,r2:0};
                    if(R.length===2)return _c2(R[0],R[1]);
                    return _c3(R[0],R[1],R[2]);
                }
                const[p,...rest]=P, D=welzl(rest,R);
                if(D&&_inC(D,p))return D;
                return welzl(rest,[...R,p]);
            }
            // subsample to avoid stack overflow on very large polygons (e.g. country-level)
            // the final radius is corrected via Haversine over all verts anyway
            const MAX_W=800;
            let wPts=pts;
            if(pts.length>MAX_W){const step=pts.length/MAX_W;wPts=Array.from({length:MAX_W},(_,i)=>pts[Math.floor(i*step)]);}
            // shuffle for expected O(n) performance
            const shuffled=wPts.slice().sort(()=>Math.random()-0.5);
            const mec=welzl(shuffled,[]);
            // convert MEC center back to lat/lon
            const mecLon=bc.lng+mec.x/(RE*cosLat)*180/Math.PI;
            const mecLat=bc.lat+mec.y/RE*180/Math.PI;
            // final radius via Haversine to farthest vertex
            let mx=0;
            verts.forEach(([vLon,vLat])=>{
                const a=Math.sin(((vLat-mecLat)*Math.PI/180)/2)**2+Math.cos(mecLat*Math.PI/180)*Math.cos(vLat*Math.PI/180)*Math.sin(((vLon-mecLon)*Math.PI/180)/2)**2;
                const d=RE*2*Math.atan2(Math.sqrt(a),Math.sqrt(1-a)); if(d>mx)mx=d;
            });
            const unc=Math.round(mx);
            document.getElementById('uncertainty-input').value=unc;
            document.getElementById('uncertainty-slider').max=Math.max(500000,Math.round(unc*1.5));
            document.getElementById('uncertainty-slider').value=unc;
            document.getElementById('uncertainty-display').textContent=unc.toLocaleString()+'m ('+milesStr(unc)+')';
            placeMarker(mecLat,mecLon); map.fitBounds(bounds,{padding:[20,20]});
        } else {
            placeMarker(lat,lon);
            // Estimate uncertainty from boundingbox when no polygon is available
            if (r.boundingbox && r.boundingbox.length === 4) {
                const RE=6371000;
                const minLat=parseFloat(r.boundingbox[0]),maxLat=parseFloat(r.boundingbox[1]);
                const minLon=parseFloat(r.boundingbox[2]),maxLon=parseFloat(r.boundingbox[3]);
                const cLat=(minLat+maxLat)/2, cLon=(minLon+maxLon)/2;
                const cosLat=Math.cos(cLat*Math.PI/180);
                const dy=(maxLat-minLat)*Math.PI/180*RE/2;
                const dx=(maxLon-minLon)*Math.PI/180*RE*cosLat/2;
                const unc=Math.round(Math.sqrt(dx*dx+dy*dy));
                if (unc > 0) {
                    document.getElementById('uncertainty-slider').max=Math.max(500000,Math.round(unc*1.5));
                    setUncertainty(unc); // also resizes the already-drawn circle to match
                }
                map.fitBounds([[minLat,minLon],[maxLat,maxLon]],{padding:[20,20]});
            } else {
                map.flyTo([lat,lon],12);
            }
        }
        renderNominatimResultsList(index);
    }
    // form submit handler (button click + Enter key) triggers the actual search; see #nominatim-form above.

    // ── Load next group ───────────────────────────────────────────────────────
    function clearSuggestionLayers() {
        if (window._suggestionLayers) window._suggestionLayers.forEach(l=>map.removeLayer(l));
        window._suggestionLayers=[];
    }
function showOverlay() {
    var o = document.getElementById('panel-overlay');
    if (o) { o.style.display = 'flex'; }
    var m = document.getElementById('map-loading');
    if (m) { m.style.display = 'flex'; }
}
function hideOverlay() {
    var o = document.getElementById('panel-overlay');
    if (o) { o.style.display = 'none'; }
    var m = document.getElementById('map-loading');
    if (m) { m.style.display = 'none'; }
}

function toggleCorrectSuggestion(id, checked) {
    if (checked) _correctSuggestionIds.add(id); else _correctSuggestionIds.delete(id);
    updateSubmitBtn();
}
function toggleCorrectGbif(ids, checked) {
    ids.forEach(function(id){ if (checked) _correctGbifOccurrenceIds.add(id); else _correctGbifOccurrenceIds.delete(id); });
    updateSubmitBtn();
}

function updateSubmitBtn() {
    var voteableIds = _currentSuggestions.filter(function(s){ return !s.is_own; }).map(function(s){ return s.id; });
    var allVoted = voteableIds.length > 0 && voteableIds.every(function(id){ return pendingVotes[id]; });
    var hasPoint = !!marker;
    // A new point in a group where everything already has coordinates would apply to nothing
    // unless something is ticked. Votes stand on their own.
    var voting = georefMode === 'vote' && allVoted;
    var hasCorrection = voting || !_isAllGeoref || _correctGbifOccurrenceIds.size > 0 || _correctSuggestionIds.size > 0;
    var enabled = voting || (georefMode === 'new' && hasPoint && hasCorrection);
    var btn = document.getElementById('submit-btn');
    btn.disabled = !enabled;
    btn.title = (!enabled && _isAllGeoref && !hasCorrection)
        ? '{{ __("Check \"Correct georef. occurrences\" on at least one card to apply your correction.") }}'
        : '';
    var hint = document.getElementById('submit-hint');
    if (hint) hint.style.display = (_isAllGeoref && !hasCorrection) ? 'block' : 'none';
    var ms = document.getElementById('mob-submit-btn'); if(ms){ ms.disabled=!enabled; ms.style.opacity=enabled?'1':'0.4'; }
}

// The records the user ticked: the GBIF cards' boxes, plus the cluster of each ticked
// suggestion card. Only these take the new georeference over their own GBIF coordinates.
function correctionIds() {
    var ids = new Set(_correctGbifOccurrenceIds);
    _correctSuggestionIds.forEach(function(sid){
        var s = _currentSuggestions.find(function(x){ return x.id == sid; });
        if (s && s.cluster_occurrence_ids) s.cluster_occurrence_ids.forEach(function(i){ ids.add(i); });
    });
    return Array.from(ids);
}

// In a group that also has records without coordinates, Submit is enabled with no
// "Correct georef. occurrences" box ticked, and the box is easy to miss. Ask before leaving
// records that sit elsewhere untouched. Returns false to cancel the submission.
function confirmUncorrected(pos) {
    if (_isAllGeoref || _correctSuggestionIds.size > 0 || _correctGbifOccurrenceIds.size > 0) return true;
    var box = document.querySelector('input[id^="correct-chk-"]');
    if (!box) return true;
    var radius = Math.max(parseFloat(document.getElementById('uncertainty-input').value) || 1000, 100);
    var away = (window._georefOccurrences || []).filter(function(o){
        return o.georef_status === 'gbif_georeferenced'
            && o.gbif_decimal_latitude
            && map.distance(pos, [parseFloat(o.gbif_decimal_latitude), parseFloat(o.gbif_decimal_longitude)]) > radius;
    }).length;
    if (!away) return true;
    if (confirm({!! json_encode(__('Occurrences here that already have coordinates away from your point: :count. They keep their own coordinates, which is right if those are correct. Only if they are wrong, press Cancel and tick "Correct georef. occurrences" on a suggestion card. Press OK to submit.')) !!}.replace(':count', away))) return true;
    var label = box.closest('label');
    label.scrollIntoView({behavior: 'smooth', block: 'center'});
    label.style.outline = '2px solid #f59e0b';
    setTimeout(function(){ label.style.outline = ''; }, 4000);
    return false;
}
function initVotingMode(suggestions) {
    _currentSuggestions = suggestions || [];
    pendingVotes = {};
    // Restore previously cast votes from the server
    _currentSuggestions.forEach(function(s) {
        if (s.my_vote) pendingVotes[s.id] = s.my_vote;
    });
    var voteableSuggestions = _currentSuggestions.filter(function(s){ return !s.is_own; });
    if (voteableSuggestions.length > 0) {
        georefMode = 'vote';
        var wrap = document.getElementById('mode-toggle-wrap');
        if (wrap) wrap.style.display = 'block';
        var hint = document.getElementById('map-click-hint');
        if (hint) hint.style.display = 'none';
        var btn = document.getElementById('mode-toggle-btn');
        if (btn) btn.textContent = '+ {{ __("Submit a different point") }}';
    } else {
        georefMode = 'new';
        var wrap = document.getElementById('mode-toggle-wrap');
        if (wrap) wrap.style.display = 'none';
        var hint = document.getElementById('map-click-hint');
        if (hint) hint.style.display = 'block';
    }
    updateSubmitBtn();
}

function toggleVote(id, vote) {
    if (pendingVotes[id] === vote) {
        delete pendingVotes[id];
    } else {
        pendingVotes[id] = vote;
        if (vote === 'agree') {
            _currentSuggestions.forEach(function(s) {
                if (s.id !== id && !s.is_own) pendingVotes[s.id] = 'disagree';
            });
        }
    }
    renderVoteButtonStates();
}

function renderVoteButtonStates() {
    _currentSuggestions.forEach(function(s) {
        var agreeBtn = document.getElementById('agree-btn-'+s.id);
        var disagreeBtn = document.getElementById('disagree-btn-'+s.id);
        var vote = pendingVotes[s.id];
        if (agreeBtn && disagreeBtn) {
            agreeBtn.style.background    = vote === 'agree'    ? '#16a34a' : '#f0fdf4';
            agreeBtn.style.color         = vote === 'agree'    ? '#ffffff' : '#16a34a';
            disagreeBtn.style.background = vote === 'disagree' ? '#ef4444' : '#fff1f2';
            disagreeBtn.style.color      = vote === 'disagree' ? '#ffffff' : '#ef4444';
        }
    });
    updateSubmitBtn();
}

function togglePointMode() {
    if (georefMode === 'vote') {
        // Activate new point mode
        georefMode = 'new';
        _currentSuggestions.forEach(function(s) { if (!s.is_own) pendingVotes[s.id] = 'disagree'; });
        renderVoteButtonStates();
        var btn = document.getElementById('mode-toggle-btn');
        if (btn) btn.textContent = '← {{ __("Back to voting") }}';
        var hint = document.getElementById('map-click-hint');
        if (hint) hint.style.display = 'block';
    } else {
        // Deactivate new point mode — clear marker, go back to vote
        georefMode = 'vote';
        resetPoint();
        pendingVotes = {};
        renderVoteButtonStates();
        var btn = document.getElementById('mode-toggle-btn');
        if (btn) btn.textContent = '+ {{ __("Submit a different point") }}';
        var hint = document.getElementById('map-click-hint');
        if (hint) hint.style.display = 'none';
    }
    updateSubmitBtn();
}

function resetPoint() {
    if(marker){map.removeLayer(marker);marker=null;}
    if(circle){map.removeLayer(circle);circle=null;}
    if(radiusHandle){map.removeLayer(radiusHandle);radiusHandle=null;}
    document.getElementById('lat-input').value='';
    document.getElementById('lng-input').value='';
    document.getElementById('uncertainty-display').textContent='';
    updateSubmitBtn();
}

function showVoteModeToast() {
    var toast = document.getElementById('vote-mode-toast');
    if (!toast) return;
    toast.style.opacity = '1'; toast.style.pointerEvents = 'auto';
    clearTimeout(window._toastTimer);
    window._toastTimer = setTimeout(function(){ toast.style.opacity='0'; toast.style.pointerEvents='none'; }, 3500);
    var btn = document.getElementById('mode-toggle-btn');
    if (btn) {
        btn.classList.remove('btn-flash');
        void btn.offsetWidth; // reflow to restart animation
        btn.classList.add('btn-flash');
    }
}

function clearPanel() {
    showOverlay();
    if(marker){map.removeLayer(marker);marker=null;} if(circle){map.removeLayer(circle);circle=null;} if(radiusHandle){map.removeLayer(radiusHandle);radiusHandle=null;}
    if(_previewMarker){map.removeLayer(_previewMarker);_previewMarker=null;}
    if(window._nominatimPolygon){map.removeLayer(window._nominatimPolygon);window._nominatimPolygon=null;}
    clearSuggestionLayers(); closeImgViewer();
    document.getElementById('submit-btn').disabled=true;
    var ms=document.getElementById('mob-submit-btn'); if(ms){ms.disabled=true;ms.style.opacity='0.4';}
    pendingVotes={}; georefMode='new'; _currentSuggestions=[]; _correctSuggestionIds=new Set(); _correctGbifOccurrenceIds=new Set();
    var _dsr=document.getElementById('dismiss-system-row'); if(_dsr) _dsr.style.display='none';
    var wrap=document.getElementById('mode-toggle-wrap'); if(wrap) wrap.style.display='none';
    var hint=document.getElementById('map-click-hint'); if(hint) hint.style.display='block';
    document.getElementById('lat-input').value=''; document.getElementById('lng-input').value='';
    document.getElementById('uncertainty-display').textContent=''; document.getElementById('remarks-input').value='';
    document.getElementById('occurrence-loading').classList.remove('hidden');
    document.getElementById('occurrence-info').classList.add('hidden');
    document.getElementById('group-gone').classList.add('hidden');
    // Clear stale content so overlay renders over blank, not old data
    document.getElementById('locality-fields').innerHTML='';
    document.getElementById('occurrences-list').innerHTML='';
    document.getElementById('suggestions-list').innerHTML='<p id="suggestions-empty" style="font-size:11px;color:#9ca3af;font-style:italic;padding:4px 0">{{ __("No suggestions yet for this group.") }}</p>';
    document.getElementById('comments-list').innerHTML='';
    closeLocalitySearchResults();
    var sgw=document.getElementById('similar-groups-wrap'); if(sgw) sgw.style.display='none';
    var sgl=document.getElementById('similar-groups-list'); if(sgl) sgl.innerHTML='';
}

// Advanced search popup (Alpine component) — the same criteria mechanism a saved Project
// uses, applied ad-hoc to the current session (window._georefAdhocCriteria, read by
// loadNextGroup() above) without ever creating a Project row. "Save as project" reuses the
// same in-progress conditions to actually persist one, via a throwaway hidden form POST
// (simpler than wiring a fetch+CSRF here for a same-origin redirect-on-success endpoint).
function advancedSearch() {
    return {
        open: false,
        country: window._georefCountry || '',
        dataset: window._georefDataset || '',
        conditions: [{field: '', operator: 'equals', value: ''}],
        countryOptions: [],
        // Raw Blade echo here, not the escaped one — this sits inside a script tag's text
        // content, not an HTML attribute. The escaped echo runs json_encode()'s output
        // through htmlspecialchars(), turning every double-quote character into an HTML
        // entity; browsers don't decode HTML entities inside script content (unlike
        // attribute values, where they do), so the JS engine saw a literal entity token and
        // threw a syntax error that broke this entire script block — advancedSearch()
        // undefined, map never initialized, page stuck loading.
        numericFields: {!! json_encode(\App\Models\Project::NUMERIC_CRITERIA_FIELDS) !!},
        textOperators: {!! json_encode(\App\Models\Project::TEXT_OPERATORS) !!},
        numericOperators: {!! json_encode(\App\Models\Project::NUMERIC_OPERATORS) !!},
        fulltextFields: {!! json_encode(\App\Models\Project::FULLTEXT_CRITERIA_FIELDS) !!},
        dropdownFields: {!! json_encode(\App\Models\Project::DROPDOWN_CRITERIA_FIELDS) !!},
        dropdownOptions: {!! json_encode($dropdownOptions ?? []) !!},
        operatorLabels: {
            equals: '=', not_equals: '{{ __('is not') }}',
            contains: '{{ __('contains') }}', not_contains: '{{ __('does not contain') }}',
            starts_with: '{{ __('starts with') }}', not_starts_with: '{{ __('does not start with') }}',
            gt: '>', lt: '<', gte: '≥', lte: '≤',
        },
        // Mirrors Project::operatorsForField() server-side — see create.blade.php's copy of
        // this same logic for the full rationale.
        operatorsFor(field) {
            if (this.numericFields.includes(field)) return this.numericOperators;
            if (this.fulltextFields.includes(field)) return this.textOperators;
            return this.textOperators.filter(function(op) { return op !== 'contains' && op !== 'not_contains'; });
        },
        onFieldChange(cond) {
            if (!this.operatorsFor(cond.field).includes(cond.operator)) {
                cond.operator = 'equals';
            }
            cond.value = '';
        },
        init() {
            var sel = document.getElementById('country-select');
            if (sel) {
                this.countryOptions = Array.from(sel.options)
                    .filter(function(o) { return o.value; })
                    .map(function(o) { return {code: o.value, name: o.textContent}; });
            }
        },
        buildCriteria() {
            return this.conditions.filter(function(c) { return c.field && c.value; });
        },
        apply() {
            var criteria = this.buildCriteria();
            window._georefCountry = this.country || '';
            window._georefDataset = this.dataset || '';
            window._georefAdhocCriteria = criteria.length ? JSON.stringify(criteria) : '';
            // Advanced search is a deliberate reset of context, not a refinement of
            // wherever the user happened to be — clear the locality-text focus cascade
            // so it doesn't silently combine with the new filters.
            window._georefFocus = '';
            var focusInputEl = document.getElementById('focus-input');
            if (focusInputEl) focusInputEl.value = '';
            var focusClearEl = document.getElementById('focus-clear');
            if (focusClearEl) focusClearEl.style.display = 'none';

            // The dedicated "Dataset: X" badge is reserved for arriving via a direct
            // ?dataset= link (from /datasets' "Georeference" button) — a dataset set here,
            // through the popup, is just one more advanced-search filter and is folded into
            // the single "Advanced search active" badge instead, same as country/criteria.
            // Showing both badges for the same dataset was the redundant/confusing state
            // being fixed here.
            document.getElementById('adhoc-filter-badge').style.display = (this.country || this.dataset || criteria.length) ? 'flex' : 'none';

            this.open = false;
            currentGroup = null; // force a fresh /next fetch instead of "skip from" the old group
            loadNextGroup();
        },
        saveAsProject() {
            var criteria = this.buildCriteria();
            if (!criteria.length) { alert('{{ __('Add at least one condition before saving as a project.') }}'); return; }
            var title = prompt('{{ __('Project title:') }}');
            if (!title) return;

            var form = document.createElement('form');
            form.method = 'POST';
            form.action = '{{ route('projects.store') }}';
            function addField(name, value) {
                var input = document.createElement('input');
                input.type = 'hidden'; input.name = name; input.value = value;
                form.appendChild(input);
            }
            addField('_token', CSRF);
            addField('title', title);
            addField('visibility', 'private');
            addField('mode', 'criteria');
            criteria.forEach(function(c, i) {
                addField('conditions['+i+'][field]', c.field);
                addField('conditions['+i+'][operator]', c.operator);
                addField('conditions['+i+'][value]', c.value);
            });
            document.body.appendChild(form);
            form.submit();
        }
    };
}

function loadNextGroup() {
    clearPanel();
    var parts = [];
    var focus = window._georefFocus;
    // When no explicit focus, derive one from the current group's locality (cascading fallback:
    // stay as geographically close as the group's own data allows). country_code deliberately
    // stops at the "country" param below, not here — it's a 2-letter code, not free text, and
    // MATCH AGAINST(...) on a term that short is a fulltext pathological case (observed hanging
    // for minutes on production, since it falls below InnoDB's default minimum token size).
    if (!focus && currentGroup) {
        focus = currentGroup.verbatim_locality || currentGroup.county || currentGroup.state_province || '';
    }
    if (focus) parts.push('focus=' + encodeURIComponent(focus));
    // Same "stay in the same place" intent as the focus cascade above, one level broader: if
    // there's no locality-level text to search AND no country filter already active, fall back
    // to the current group's own country via the real (indexed) country scope instead of no
    // scope at all. Only when a country filter isn't already driving the request — don't
    // override an explicit one.
    var countryParam = window._georefCountry || (!focus && currentGroup ? currentGroup.country_code : '') || '';
    if (countryParam) parts.push('country=' + encodeURIComponent(countryParam));
    if (window._georefDataset) parts.push('dataset=' + encodeURIComponent(window._georefDataset));
    if (window._georefProject) parts.push('project=' + encodeURIComponent(window._georefProject));
    if (window._georefAdhocCriteria) parts.push('criteria=' + encodeURIComponent(window._georefAdhocCriteria));
    if (currentGroup) parts.push('exclude=' + currentGroup.id);
    fetch(APP_URL+'/georef/next?' + parts.join('&'), {headers:{'X-CSRF-TOKEN':CSRF,'Accept':'application/json'}})
    .then(function(r){ if(!r.ok) throw new Error(r.status); return r.json(); })
    .then(data=>{
        hideOverlay();
        document.getElementById('occurrence-loading').classList.add('hidden');
        if(data.group){
            addToHistory(data.group);
            currentGroup=data.group;
            renderGroup(data.group,data.occurrences,data.ungeoref_total||0,data.georef_occurrences||[],data.suggestions,data.comments,data.similar_groups||[],data.not_georeferenceable_count||0);
            updateUrl(data.group.id);
        } else {
            document.getElementById('occurrence-info').classList.remove('hidden');
            let msg;
            if (data.focus_no_results) {
                msg = '<p style="color:#ef4444;font-size:11px">No localities found for "' + window._georefFocus + '". Try a different spelling.</p>';
            } else {
                msg = '<p style="color:#9ca3af;font-size:11px">'+TXT.noOcc+'</p>';
            }
            document.getElementById('locality-fields').innerHTML=msg;
        }
    })
    .catch(()=>{ window.location.reload(); });
}

function loadGroup(groupId) {
    clearPanel();
    fetch(APP_URL+'/georef/group/'+groupId, {headers:{'X-CSRF-TOKEN':CSRF,'Accept':'application/json'}})
    .then(r=>{
        if (r.status === 404) { showGroupGone(groupId); return null; }
        // Only a real 404 means "merged away". A 5xx/timeout is a temporary failure and
        // must not be reported as a vanished locality (nor drop the id from history).
        if (!r.ok) { showGroupLoadError(); return null; }
        return r.json();
    })
    .then(data=>{
        if (!data) return; // 404 already handled above
        hideOverlay();
        document.getElementById('occurrence-loading').classList.add('hidden');
        if(data.group){
            currentGroup=data.group;
            addToHistory(data.group);
            renderGroup(data.group,data.occurrences,data.ungeoref_total||0,data.georef_occurrences||[],data.suggestions,data.comments,data.similar_groups||[],data.not_georeferenceable_count||0);
            updateUrl(data.group.id);
            updateHistoryNav();
        } else {
            showGroupGone(groupId);
        }
    })
    .catch(()=>{ showGroupLoadError(); });
}

function showGroupLoadError() {
    hideOverlay();
    document.getElementById('occurrence-loading').classList.add('hidden');
    document.getElementById('occurrence-info').classList.add('hidden');
    document.getElementById('group-gone-text').classList.add('hidden');
    document.getElementById('gbif-notfound-text').classList.add('hidden');
    document.getElementById('group-error-text').classList.remove('hidden');
    document.getElementById('group-gone').classList.remove('hidden');
}

// Shown by the server (submit's signup_prompt) once per session to an anonymous contributor
// right after their first submission: only an account can be told when the community validates,
// votes on or comments on their work. Inline styles on purpose — fixed colours stay readable in
// both light and dark mode. It survives the jump to the next locality and closes with ×.
function showSignupPrompt() {
    if (document.getElementById('signup-prompt')) return;
    var box = document.createElement('div');
    box.id = 'signup-prompt';
    box.setAttribute('role', 'status');
    box.style.cssText = 'position:fixed;left:50%;bottom:20px;transform:translateX(-50%);z-index:9999;max-width:min(92vw,440px);display:flex;gap:12px;align-items:center;padding:12px 14px;background:#fff;color:#111827;border:1px solid #bbf7d0;border-radius:10px;box-shadow:0 8px 24px rgba(0,0,0,.18);font-size:13px;line-height:1.35';
    var text = document.createElement('span');
    text.setAttribute('dir', 'auto');
    text.textContent = @json(__('Create an account to be notified when the community validates, votes on or comments on your georeferences.'));
    var link = document.createElement('a');
    link.href = @json(route('register'));
    link.textContent = @json(__('Create account'));
    link.style.cssText = 'flex:none;padding:6px 12px;border-radius:6px;background:#16a34a;color:#fff;font-weight:600;text-decoration:none;white-space:nowrap';
    var close = document.createElement('button');
    close.type = 'button';
    close.setAttribute('aria-label', @json(__('Close')));
    close.textContent = '×';
    close.style.cssText = 'flex:none;border:0;background:none;color:#6b7280;font-size:20px;line-height:1;cursor:pointer;padding:0 2px';
    close.addEventListener('click', function(){ box.remove(); });
    box.append(text, link, close);
    document.body.appendChild(box);
}

// ?gbif=<key> for a specimen georeference.it has no locality group for (not imported yet).
function showOccurrenceNotFound() {
    hideOverlay();
    document.getElementById('occurrence-loading').classList.add('hidden');
    document.getElementById('occurrence-info').classList.add('hidden');
    document.getElementById('group-gone-text').classList.add('hidden');
    document.getElementById('group-error-text').classList.add('hidden');
    document.getElementById('gbif-notfound-text').classList.remove('hidden');
    document.getElementById('group-gone').classList.remove('hidden');
}

// Locality groups can be merged/renumbered by a GBIF data refresh, so an id from
// browsing history, a bookmark, or a shared link can 404 later. Rather than leaving
// the panel silently blank, show an explanation and drop the stale entry from
// history so back/forward navigation doesn't keep landing on it.
function showGroupGone(groupId) {
    hideOverlay();
    document.getElementById('occurrence-loading').classList.add('hidden');
    document.getElementById('occurrence-info').classList.add('hidden');
    document.getElementById('group-error-text').classList.add('hidden');
    document.getElementById('gbif-notfound-text').classList.add('hidden');
    document.getElementById('group-gone-text').classList.remove('hidden');
    document.getElementById('group-gone').classList.remove('hidden');
    sessionHistory = sessionHistory.filter(function(g){ return g.id !== groupId; });
    historyIndex = Math.min(historyIndex, sessionHistory.length - 1);
    localStorage.setItem('georef_history', JSON.stringify(sessionHistory));
    localStorage.setItem('georef_index', historyIndex);
    updateHistoryNav();
}

function addToHistory(group) {
    sessionHistory = sessionHistory.filter(function(g){ return g.id !== group.id; });
    sessionHistory.push({ id: group.id, label: buildGroupLabel(group) });
    historyIndex = sessionHistory.length - 1;
    localStorage.setItem('georef_history', JSON.stringify(sessionHistory));
    localStorage.setItem('georef_index', historyIndex);
    updateHistoryNav();
}

function buildGroupLabel(group) {
    return [group.verbatim_locality, group.municipality, group.county, group.state_province, group.country_code]
        .filter(Boolean).join(', ');
}

function updateUrl(groupId) {
    // Preserve the active scope (project/dataset/country/ad-hoc criteria) alongside the
    // group id — this used to just replace the whole query string with "?group=X" on every
    // navigation, silently dropping project= (and dataset=/country=/criteria=) from the URL.
    // A reload afterward read the now-bare URL on boot and lost the project context entirely.
    var parts = ['group=' + groupId];
    if (window._georefCountry) parts.push('country=' + encodeURIComponent(window._georefCountry));
    if (window._georefDataset) parts.push('dataset=' + encodeURIComponent(window._georefDataset));
    if (window._georefProject) parts.push('project=' + encodeURIComponent(window._georefProject));
    if (window._georefAdhocCriteria) parts.push('criteria=' + encodeURIComponent(window._georefAdhocCriteria));
    var url = window.location.pathname + '?' + parts.join('&');
    history.pushState({ groupId: groupId }, '', url);
}

function updateHistoryNav() {
    var prevBtn = document.getElementById('hist-prev');
    var nextBtn = document.getElementById('hist-next');
    var counter = document.getElementById('hist-counter');
    if(prevBtn) { prevBtn.disabled = historyIndex <= 0; prevBtn.style.color = historyIndex <= 0 ? '#d1d5db' : '#374151'; }
    if(nextBtn) { nextBtn.disabled = historyIndex >= sessionHistory.length - 1; nextBtn.style.color = historyIndex >= sessionHistory.length - 1 ? '#d1d5db' : '#374151'; }
    if(counter) counter.textContent = sessionHistory.length > 0 ? (historyIndex + 1) + '/' + sessionHistory.length : '0/0';
}

    // ── Render group ──────────────────────────────────────────────────────────
    let _currentOccurrences = [];
    var _ungeorefTotal = 0;
    var _ungeorefLoaded = 0;
    var _correctSuggestionIds = new Set();
    var _correctGbifOccurrenceIds = new Set();
    var _isAllGeoref = false;

    var _hasSuggestionColor = null;

    var _statusBadge = {
        'gbif_georeferenced': ['#6b7280','georeferenced'],
        'gbif_reviewed':      ['#16a34a','georeferenced ✓'],
        'validated':          ['#16a34a','validated ✓'],
        'has_suggestion':     ['#f59e0b','has suggestion'],
        'conflicted':         ['#ef4444','conflicted'],
        'ungeoreferenced':    ['#d1d5db','not georef'],
        'not_georeferenceable': ['#9ca3af','not georeferenceable'],
    };

    function renderOccRowHtml(o, showCheckbox) {
        var hasSugColor = _hasSuggestionColor || '#f59e0b';
        var badges = Object.assign({}, _statusBadge, {'has_suggestion': [hasSugColor,'has suggestion']});
        var label=[o.recorded_by,o.event_date].filter(Boolean).join(' · ')||o.gbif_occurrence_key;
        var taxon=o.scientific_name||'', meta=[o.institution_code,o.collection_code].filter(Boolean).join(' · ');
        var bv = badges[o.georef_status] || ['#d1d5db','—'];
        var badgeColor=bv[0], badgeLabel=bv[1];
        var media = null;
        if (o.media && o.media.length > 0) {
            media = o.media.find(function(m){
                return m.identifier && !m.identifier.includes('manifest') &&
                    (/\.(jpg|jpeg|png|gif|webp|tif|tiff)(\?.*)?$/i.test(m.identifier)||(m.format&&m.format.startsWith('image/')));
            }) || o.media[0];
        }
        var badge='<span style="flex-shrink:0;font-size:9px;font-weight:600;padding:1px 4px;border-radius:3px;background:'+badgeColor+'20;color:'+badgeColor+';border:1px solid '+badgeColor+'40;white-space:nowrap">'+badgeLabel+'</span>';
        // Red-outlined pill, only when set — most specimens carry no typeStatus, so this
        // stays absent for the common case and only draws attention (holotype, isotype,
        // etc. are nomenclaturally significant) when GBIF actually published one.
        var typeStatusPill = o.type_status ? '<span style="flex-shrink:0;font-size:9px;font-weight:600;padding:1px 4px;border-radius:3px;background:#fef2f2;color:#dc2626;border:1px solid #dc2626;white-space:nowrap">'+escHtml(o.type_status)+'</span>' : '';
        var imgBtn='';
        if(media){
            var isDirectImg = media.identifier && !media.identifier.includes('manifest') &&
                (/\.(jpg|jpeg|png|gif|webp)(\?.*)?$/i.test(media.identifier)||(media.format&&media.format.startsWith('image/')));
            var btnStyle='flex-shrink:0;width:28px;height:28px;border-radius:4px;overflow:hidden;border:1px solid #e5e7eb;cursor:pointer;display:flex;align-items:center;justify-content:center;background:#f9fafb;';
            var btnContent = isDirectImg
                ? '<img src="'+gbifThumbUrl(media.identifier)+'" style="width:28px;height:28px;object-fit:cover" loading="lazy" onerror="if(!this.dataset.fb){this.dataset.fb=\'1\';this.src=this.closest(\'.img-btn\').dataset.src;}else{this.style.display=\'none\';this.parentElement.innerHTML=\'📷\';this.parentElement.style.fontSize=\'14px\';}">'
                : '<span style="font-size:14px" title="{{ __("View specimen image") }}">📷</span>';
            imgBtn='<button class="img-btn" style="'+btnStyle+'" data-src="'+media.identifier+'" data-title="'+(media.title||'').replace(/"/g,'&quot;')+'" data-link="'+media.identifier+'">'+btnContent+'</button>';
        }
        var cbHtml = showCheckbox ? '<input type="checkbox" class="occurrence-checkbox" value="'+o.id+'" checked style="flex-shrink:0;margin-top:2px">' : '';
        return '<div class="occ-row" data-institution="'+(o.institution_code||'')+'" style="font-size:11px;border-radius:4px;border:1px solid transparent;padding:2px 0">'+
            '<div style="display:flex;align-items:flex-start;gap:6px;padding:4px 6px">'+
            cbHtml+
            '<div style="flex:1;min-width:0">'+
            (taxon?'<div class="dark-text" style="font-style:italic;word-break:break-word;line-height:1.2">'+taxon+'</div>':'')+
            '<div style="color:#9ca3af;word-break:break-word">'+label+'</div>'+
            (meta?'<div style="color:#9ca3af">'+meta+'</div>':'')+
            (typeStatusPill?'<div style="margin-top:2px">'+typeStatusPill+'</div>':'')+
            '</div>'+badge+
            '<a href="https://www.gbif.org/occurrence/'+o.gbif_occurrence_key+'" target="_blank" style="color:#16a34a;flex-shrink:0;text-decoration:none;font-size:10px;white-space:nowrap">GBIF ↗</a>'+
            imgBtn+'</div></div>';
    }

    // Two-click confirmation (not native confirm() — see the ORCID disconnect fix for why
    // that was unreliable). This marks the whole locality group as not georeferenceable
    // ("in the woods", no usable place name) — not a single occurrence.
    // Single group-level button, toggling between "mark" (🚫, nothing marked yet) and
    // "undo" (↩️, group already has occurrences marked not-georeferenceable) — both the
    // mark and the undo act on the whole group, never a single occurrence.
    var NOT_GEOREF_MARK_TITLE = {!! json_encode(__('Mark this locality as not georeferenceable — no usable locality info (e.g. \'in the woods\', no country given)')) !!};
    var NOT_GEOREF_UNDO_TITLE = {!! json_encode(__('Undo: this locality is currently marked as not georeferenceable')) !!};

    function setNotGeorefButtonState(count) {
        var btn = document.getElementById('not-georef-group-btn');
        if (!btn) return;
        btn.dataset.mode = count > 0 ? 'undo' : 'mark';
        btn.dataset.confirming = '0';
        clearTimeout(btn._resetTimer);
        btn.disabled = false;
        if (count > 0) {
            btn.textContent = '↩️';
            btn.title = NOT_GEOREF_UNDO_TITLE;
            btn.style.color = '#2563eb';
            btn.style.borderColor = '#dbeafe';
        } else {
            btn.textContent = '🚫';
            btn.title = NOT_GEOREF_MARK_TITLE;
            btn.style.color = '#9ca3af';
            btn.style.borderColor = '#e5e7eb';
        }
    }

    document.getElementById('not-georef-group-btn').addEventListener('click', function(e) {
        var btn = e.target;
        if (!currentGroup) return;
        var mode = btn.dataset.mode || 'mark';
        var confirmColor = '#ef4444';

        if (btn.dataset.confirming !== '1') {
            btn.dataset.confirming = '1';
            btn.dataset.original = btn.textContent;
            btn.dataset.originalColor = btn.style.color;
            btn.dataset.originalBorder = btn.style.borderColor;
            btn.textContent = {!! json_encode(__('Confirm?')) !!};
            btn.style.color = confirmColor;
            btn.style.borderColor = confirmColor;
            btn._resetTimer = setTimeout(function () {
                btn.dataset.confirming = '0';
                btn.textContent = btn.dataset.original;
                btn.style.color = btn.dataset.originalColor;
                btn.style.borderColor = btn.dataset.originalBorder;
            }, 4000);
            return;
        }

        clearTimeout(btn._resetTimer);
        btn.disabled = true;
        fetch(APP_URL + '/georef/group/' + currentGroup.id + '/not-georeferenceable', {
            method: mode === 'undo' ? 'DELETE' : 'POST',
            headers: {'X-CSRF-TOKEN': CSRF, 'Content-Type': 'application/json', 'Accept': 'application/json'},
        })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                if (d.success) {
                    // Marking as not-georeferenceable is a completed action, like a submit —
                    // advance, same as everywhere else. Undoing it is the opposite intent
                    // (the user changed their mind and wants to work on this group after
                    // all), so it reloads the same group instead of skipping past it.
                    if (mode === 'undo') { loadGroup(currentGroup.id); } else { loadNextGroup(); }
                } else {
                    btn.disabled = false;
                    btn.dataset.confirming = '0';
                    btn.textContent = btn.dataset.original;
                    btn.style.color = btn.dataset.originalColor;
                    btn.style.borderColor = btn.dataset.originalBorder;
                }
            });
    });

    function renderOccurrenceRows(occurrences, append) {
        var html = occurrences.map(function(o){ return renderOccRowHtml(o, true); }).join('');
        var list = document.getElementById('occurrences-list');
        if (append) { list.insertAdjacentHTML('beforeend', html); }
        else { list.innerHTML = html; }
        list.querySelectorAll('.img-btn').forEach(function(btn){
            btn.addEventListener('click',function(e){e.stopPropagation();openImgViewer(this.dataset.src,this.dataset.title,this.dataset.link);});
        });
    }

    function occSelectAll(checked) {
        document.querySelectorAll('#occurrences-list .occurrence-checkbox').forEach(function(cb){ cb.checked = checked; });
    }
    function occSelectByInstitution(code) {
        document.querySelectorAll('#occurrences-list .occ-row').forEach(function(row){
            var cb = row.querySelector('.occurrence-checkbox');
            if (!cb) return;
            cb.checked = !code || row.dataset.institution === code;
        });
    }

    function loadMoreUngeoref() {
        if (!currentGroup) return;
        fetch(APP_URL+'/georef/group/'+currentGroup.id+'/ungeoref-occurrences?offset='+_ungeorefLoaded,
            {headers:{'X-CSRF-TOKEN':CSRF,'Accept':'application/json'}})
        .then(r=>r.json()).then(function(d){
            if (!d.occurrences || !d.occurrences.length) return;
            _currentOccurrences = _currentOccurrences.concat(d.occurrences);
            _ungeorefLoaded += d.occurrences.length;
            renderOccurrenceRows(d.occurrences, true);
            updateLoadMoreBtn();
        });
    }

    function updateLoadMoreBtn() {
        var btn = document.getElementById('load-more-occ-btn');
        if (!btn) return;
        var remaining = _ungeorefTotal - _ungeorefLoaded;
        if (remaining > 0) {
            btn.style.display = 'block';
            btn.textContent = '{{ __("Load more") }} (' + remaining + ')';
        } else {
            btn.style.display = 'none';
        }
    }

    // Occurrence popup (for suggestion georef occurrences)
    var _occPopupOffset = 0;
    var _occPopupTotal = 0;
    var _occPopupSuggId = null;
    var _occPopupGroupId = null;
    var _occPopupGroupAll = false;
    var _occPopupIds = [];

    // `all` shows every occurrence in the group, not just ungeoreferenced ones — needed
    // for already-georeferenced matches, whose groups typically have nothing left
    // ungeoreferenced (that's the whole reason they surfaced as a match).
    function openGroupOccPopup(groupId, count, all) {
        _occPopupSuggId = null;
        _occPopupGroupId = groupId;
        _occPopupGroupAll = !!all;
        _occPopupOffset = 0;
        _occPopupTotal = count;
        _occPopupIds = [];
        openPopupAvoidingOverlap(document.getElementById('occ-popup'), null);
        document.getElementById('occ-popup-list').innerHTML = '<p style="color:#9ca3af;font-size:11px;padding:8px">{{ __("Loading...") }}</p>';
        document.getElementById('occ-popup-loadmore').style.display = 'none';
        fetchOccPopupPage(true);
    }

    function openOccPopup(suggId, count, ids) {
        _occPopupGroupId = null;
        _occPopupGroupAll = false;
        _occPopupSuggId = suggId;
        _occPopupOffset = 0;
        _occPopupTotal = count;
        _occPopupIds = ids || [];
        openPopupAvoidingOverlap(document.getElementById('occ-popup'), null);
        document.getElementById('occ-popup-list').innerHTML = '<p style="color:#9ca3af;font-size:11px;padding:8px">{{ __("Loading...") }}</p>';
        document.getElementById('occ-popup-loadmore').style.display = 'none';
        fetchOccPopupPage(true);
    }

    function openGbifOccPopup(ids) {
        _occPopupSuggId = null;
        _occPopupGroupId = null;
        _occPopupOffset = 0;
        _occPopupTotal = ids.length;
        _occPopupIds = ids;
        openPopupAvoidingOverlap(document.getElementById('occ-popup'), null);
        document.getElementById('occ-popup-list').innerHTML = '<p style="color:#9ca3af;font-size:11px;padding:8px">{{ __("Loading...") }}</p>';
        document.getElementById('occ-popup-loadmore').style.display = 'none';
        fetchOccPopupPage(true);
    }

    function fetchOccPopupPage(reset) {
        var url;
        if (_occPopupGroupId) {
            url = _occPopupGroupAll
                ? APP_URL+'/georef/group/'+_occPopupGroupId+'/occurrences?offset='+_occPopupOffset
                : APP_URL+'/georef/group/'+_occPopupGroupId+'/ungeoref-occurrences?offset='+_occPopupOffset;
        } else {
            var pageIds = _occPopupIds.slice(_occPopupOffset, _occPopupOffset + 100);
            url = _occPopupSuggId
                ? APP_URL+'/georef/suggestion/'+_occPopupSuggId+'/georef-occurrences?ids='+pageIds.join(',')
                : APP_URL+'/georef/occurrences-by-ids?ids='+pageIds.join(',');
        }
        fetch(url,
            {headers:{'X-CSRF-TOKEN':CSRF,'Accept':'application/json'}})
        .then(r=>r.json()).then(function(d){
            var rows = (d.occurrences||[]).map(function(o){ return renderOccRowHtml(o, false); }).join('');
            var list = document.getElementById('occ-popup-list');
            if (reset) {
                list.innerHTML = rows;
                list.querySelectorAll('.img-btn').forEach(function(btn){
                    btn.addEventListener('click',function(e){e.stopPropagation();openImgViewer(this.dataset.src,this.dataset.title,this.dataset.link);});
                });
            } else {
                list.insertAdjacentHTML('beforeend', rows);
                list.querySelectorAll('.img-btn:not([data-bound])').forEach(function(btn){
                    btn.dataset.bound='1';
                    btn.addEventListener('click',function(e){e.stopPropagation();openImgViewer(this.dataset.src,this.dataset.title,this.dataset.link);});
                });
            }
            _occPopupOffset += 100;
            var btn = document.getElementById('occ-popup-loadmore');
            btn.style.display = _occPopupOffset < _occPopupTotal ? 'block' : 'none';
            if (_occPopupOffset < _occPopupTotal)
                btn.textContent = '{{ __("Load more") }} (' + (_occPopupTotal - _occPopupOffset) + ')';
        });
    }

    var _simSuggMap = {};

    function simSelectAll()       { document.querySelectorAll('.similar-group-cb').forEach(cb => cb.checked = true); }
    function simSelectNone()      { document.querySelectorAll('.similar-group-cb').forEach(cb => cb.checked = false); }
    function simSelectPending()   { document.querySelectorAll('.similar-group-cb').forEach(cb => cb.checked = parseInt(cb.dataset.pending||0) > 0); }
    function simSelectUngeoref()  { document.querySelectorAll('.similar-group-cb').forEach(cb => cb.checked = parseInt(cb.dataset.ungeoref||0) > 0); }
    function simSelectValidated() { document.querySelectorAll('.similar-group-cb').forEach(cb => cb.checked = parseInt(cb.dataset.validated||0) > 0); }

    function renderSimilarGroups(groups) {
        const wrap = document.getElementById('similar-groups-wrap');
        const list = document.getElementById('similar-groups-list');
        _simSuggMap = {};
        if (!groups || !groups.length) { wrap.style.display = 'none'; list.innerHTML = ''; return; }
        wrap.style.display = 'block';
        list.innerHTML = groups.map(function(g) {
            const statusBits = [];
            if (g.validated_count > 0)       statusBits.push('<span style="color:#16a34a">'+g.validated_count+' validated</span>');
            if (g.pending_count > 0)         statusBits.push('<span style="color:#f59e0b">'+g.pending_count+' pending</span>');
            if (g.ungeoreferenced_count > 0) statusBits.push('<span style="color:#9ca3af">'+g.ungeoreferenced_count+' ungeoref</span>');

            const locationParts = [g.municipality, g.county, g.state_province, g.country_code].filter(Boolean);
            const locationHtml = locationParts.length
                ? '<div style="font-size:10px;color:#9ca3af;margin-top:1px">'+escHtml(locationParts.join(', '))+'</div>'
                : '';

            const suggHtml = (g.suggestions && g.suggestions.length) ? g.suggestions.map(function(s) {
                const key = 'ss_'+s.id;
                _simSuggMap[key] = s;
                const uncM = s.coordinate_uncertainty_m ? Math.round(s.coordinate_uncertainty_m) : 0;
                const remarksHtml = (!s.is_system && s.georeference_remarks)
                    ? '<span class="remarks-btn" data-remarks="'+escHtml(s.georeference_remarks).replace(/'/g,'&#39;')+'" style="cursor:pointer;font-size:9px;font-weight:600;padding:1px 5px;border-radius:3px;background:#fef3c7;color:#92400e;border:1px solid #fcd34d;white-space:nowrap;flex-shrink:0;">remarks</span>'
                    : '';
                // Hide "Use this" if coordinates match any existing suggestion in the current group
                const sameAsExisting = _currentSuggestions.some(function(cs) {
                    return Math.abs(parseFloat(cs.decimal_latitude)  - parseFloat(s.decimal_latitude))  < 0.0001
                        && Math.abs(parseFloat(cs.decimal_longitude) - parseFloat(s.decimal_longitude)) < 0.0001;
                });
                const simPts = s.total_points || 0;
                const simMarkerPct = Math.min(100, Math.max(0, (simPts + THRESHOLD) / (2 * THRESHOLD) * 100));
                return '<div class="sugg-card" style="font-size:11px;border-radius:6px;padding:8px;margin-top:4px;">'
                    + '<div style="display:flex;justify-content:space-between">'
                    + '<span class="dark-text" style="font-weight:500">'+parseFloat(s.decimal_latitude).toFixed(5)+', '+parseFloat(s.decimal_longitude).toFixed(5)+'</span>'
                    + '<span style="color:#9ca3af">±'+uncM+'m</span>'
                    + '</div>'
                    + '<div style="display:flex;justify-content:flex-end;margin-top:4px;">'
                    + '<button onclick="openGroupOccPopup('+g.id+','+g.occurrence_count+')" style="font-size:10px;color:#3b82f6;background:none;border:none;cursor:pointer;padding:0;">'+g.occurrence_count+' {{ __("occurrences") }} · {{ __("see list") }} ↗</button>'
                    + '</div>'
                    + '<div style="display:flex;justify-content:space-between;margin-top:4px;color:#9ca3af">'
                    + '<span style="display:flex;align-items:center;gap:5px;">'+(s.submitted_by||'System')+remarksHtml+'</span>'
                    + '</div>'
                    + '<div onclick="showVotesPopup('+s.id+',event)" style="cursor:pointer;position:relative;height:6px;border-radius:4px;margin-top:6px;background:linear-gradient(to right,#b91c1c,#f59e0b,#15803d);">'
                    + '<div style="position:absolute;top:0;height:100%;width:2px;background:rgba(0,0,0,0.5);transform:translateX(-50%);left:'+simMarkerPct+'%;pointer-events:none;"></div>'
                    + '</div>'
                    + '<div style="font-size:9px;color:#9ca3af;margin-top:2px;text-align:right">'+(simPts>0?'+':'')+simPts+' / '+THRESHOLD+'</div>'
                    + '<div style="display:flex;gap:8px;margin-top:4px;align-items:center;">'
                    + '<button onclick="previewSuggestion('+parseFloat(s.decimal_latitude)+','+parseFloat(s.decimal_longitude)+','+uncM+')" style="color:#3b82f6;background:none;border:none;cursor:pointer;font-size:10px;padding:0">'+TXT.previewMap+'</button>'
                    + (sameAsExisting ? '' : '<button onclick="useSimilarSuggestion(\''+key+'\')" class="use-similar-btn" style="font-size:10px;font-weight:600;padding:2px 8px;border-radius:4px;cursor:pointer;">Use this</button>')
                    + '</div>'
                    + '</div>';
            }).join('') : '<div style="display:flex;justify-content:flex-end;margin-top:4px;">'
                + '<button onclick="openGroupOccPopup('+g.id+','+g.occurrence_count+')" style="font-size:10px;color:#3b82f6;background:none;border:none;cursor:pointer;padding:0;">'+g.occurrence_count+' {{ __("occurrences") }} · {{ __("see list") }} ↗</button>'
                + '</div>';

            return '<div style="border:1px solid #fed7aa;border-radius:6px;padding:6px 8px;background:#fff7ed;">'
                + '<label style="display:flex;align-items:flex-start;gap:6px;cursor:pointer;">'
                + '<input type="checkbox" class="similar-group-cb" data-id="'+g.id+'" data-pending="'+g.pending_count+'" data-ungeoref="'+g.ungeoreferenced_count+'" data-validated="'+g.validated_count+'" checked '
                + 'style="margin-top:2px;flex-shrink:0;accent-color:#ea580c;">'
                + '<div style="min-width:0;flex:1;">'
                + '<div style="display:flex;align-items:center;gap:4px;">'
                + '<span style="font-size:10px;font-weight:600;color:#c2410c;word-break:break-word">'+escHtml(g.verbatim_locality || '—')+'</span>'
                + '<span title="{{ __("Checking this will create a new pending suggestion for this location group with the same coordinates. It will need to be validated by other members before being applied to any occurrences.") }}" style="display:inline-flex;align-items:center;justify-content:center;width:13px;height:13px;border-radius:50%;background:#d1d5db;color:#374151;font-size:9px;font-weight:700;cursor:help;flex-shrink:0;">i</span>'
                + '</div>'
                + locationHtml
                + '<div style="font-size:10px;color:#6b7280;margin-top:1px;display:flex;align-items:center;gap:6px;">'
                + (statusBits.join(' · ') || '')
                + '</div>'
                + '</div>'
                + '</label>'
                + suggHtml
                + '</div>';
        }).join('');

        list.querySelectorAll('.remarks-btn').forEach(function(btn) {
            btn.addEventListener('click', function(e) {
                e.stopPropagation();
                var existing = document.getElementById('remarks-popup');
                if (existing) existing.remove();
                var popup = document.createElement('div');
                popup.id = 'remarks-popup';
                popup.style.cssText = 'position:fixed;z-index:9999;background:#fffbeb;border:1px solid #fcd34d;border-radius:6px;padding:8px 10px;font-size:11px;color:#78350f;max-width:240px;box-shadow:0 4px 12px rgba(0,0,0,0.15);line-height:1.5;';
                popup.textContent = btn.dataset.remarks;
                document.body.appendChild(popup);
                var r = btn.getBoundingClientRect();
                popup.style.left = Math.min(r.left, window.innerWidth - popup.offsetWidth - 8) + 'px';
                popup.style.top  = (r.bottom + 4) + 'px';
                var close = function(){ popup.remove(); document.removeEventListener('click', close); };
                setTimeout(function(){ document.addEventListener('click', close); }, 0);
            });
        });
    }

    async function showVotesPopup(suggestionId, event) {
        event.stopPropagation();
        var anchor = event.currentTarget;
        var existing = document.getElementById('votes-popup');
        if (existing) existing.remove();
        var popup = document.createElement('div');
        popup.id = 'votes-popup';
        popup.style.cssText = 'position:fixed;z-index:9999;background:#fff;border:1px solid #e5e7eb;border-radius:6px;padding:8px 10px;font-size:11px;color:#374151;max-width:260px;box-shadow:0 4px 12px rgba(0,0,0,0.15);line-height:1.6;';
        popup.textContent = TXT.loadingVotes;
        document.body.appendChild(popup);
        var r = anchor.getBoundingClientRect();
        popup.style.left = Math.min(r.left, window.innerWidth - 268) + 'px';
        popup.style.top  = (r.bottom + 4) + 'px';
        var close = function(){ popup.remove(); document.removeEventListener('click', close); };
        setTimeout(function(){ document.addEventListener('click', close); }, 0);
        try {
            const data = await (await fetch(APP_URL+'/georef/suggestion/'+suggestionId+'/votes')).json();
            if (!document.body.contains(popup)) return; // closed before it loaded
            var fmt = function(list) { return list.map(function(v){ return escHtml(v.name)+' ('+v.points+(v.points===1?' pt':' pts')+')'; }).join(', '); };
            var html = '';
            if (data.agree.length) html += '<div><strong style="color:#15803d">'+TXT.agreed+':</strong> '+fmt(data.agree)+'</div>';
            if (data.disagree.length) html += '<div style="margin-top:4px"><strong style="color:#b91c1c">'+TXT.disagreed+':</strong> '+fmt(data.disagree)+'</div>';
            popup.innerHTML = html || '<span style="color:#9ca3af">'+TXT.noVotesYet+'</span>';
        } catch(e) { popup.textContent = TXT.searchFailed; }
    }

    function useSimilarSuggestion(key) {
        const s = _simSuggMap[key];
        if (!s) return;
        // Pre-fill the georef form with coords+uncertainty from the similar group's suggestion
        const lat = parseFloat(s.decimal_latitude);
        const lng = parseFloat(s.decimal_longitude);
        placeMarker(lat, lng);
        if (s.coordinate_uncertainty_m) {
            const uncInput = document.getElementById('uncertainty-input');
            if (uncInput) { uncInput.value = Math.round(s.coordinate_uncertainty_m); uncInput.dispatchEvent(new Event('input')); }
        }
        const remarksInput = document.getElementById('remarks-input');
        if (remarksInput && s.georeference_remarks) remarksInput.value = s.georeference_remarks;
        // Switch to point-submission mode if currently in voting mode
        if (georefMode !== 'new') {
            const modeBtn = document.getElementById('mode-toggle-btn');
            if (modeBtn) modeBtn.click();
        }
        updateSubmitBtn();
        // Scroll to form
        const formWrap = document.querySelector('.p-4.overflow-y-auto');
        if (formWrap) formWrap.scrollIntoView({behavior:'smooth',block:'nearest'});
    }

    function escHtml(s) {
        return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }

    function renderGroup(group, occurrences, ungeorefTotal, georefOccurrences, suggestions, comments, similarGroups, notGeoreferenceableCount) {
        hideFocusDropdown();
        document.getElementById('occurrence-info').classList.remove('hidden');
        _currentOccurrences = occurrences;
        _ungeorefTotal = ungeorefTotal;
        _ungeorefLoaded = occurrences.length;
        _correctSuggestionIds = new Set();
        _correctGbifOccurrenceIds = new Set();
        _isAllGeoref = (ungeorefTotal === 0 && georefOccurrences.length > 0);
        window._georefOccurrences = georefOccurrences;
        // Visible while the group still has occurrences that could receive a
        // georeference, OR already has some marked not-georeferenceable (so it can be
        // undone). Guarded: if the page's cached view predates this button, a hard
        // crash here must not take down the rest of renderGroup().
        var notGeorefGroupBtnEl = document.getElementById('not-georef-group-btn');
        if (notGeorefGroupBtnEl) {
            notGeorefGroupBtnEl.style.display = (ungeorefTotal > 0 || notGeoreferenceableCount > 0) ? '' : 'none';
            setNotGeorefButtonState(notGeoreferenceableCount || 0);
        }
        const fieldDefs = [
            {key:'verbatim_locality', label:{!! json_encode(__('Locality')) !!}},
            {key:'municipality',      label:{!! json_encode(__('Municipality')) !!}},
            {key:'county',            label:{!! json_encode(__('County')) !!}},
            {key:'state_province',    label:{!! json_encode(__('State / Province')) !!}},
            {key:'island',            label:{!! json_encode(__('Island')) !!}},
            {key:'island_group',      label:{!! json_encode(__('Island group')) !!}},
            {key:'water_body',        label:{!! json_encode(__('Water body')) !!}},
            {key:'country_code',      label:{!! json_encode(__('Country')) !!}},
            {key:'continent',         label:{!! json_encode(__('Continent')) !!}},
            {key:'higher_geography',  label:{!! json_encode(__('Higher geography')) !!}},
            {key:'location_remarks',  label:{!! json_encode(__('Location remarks')) !!}},
        ];
        document.getElementById('locality-fields').innerHTML=fieldDefs
            .filter(d=>group[d.key])
            .map(d=>
                '<div style="margin-bottom:5px">'+
                '<div style="color:#9ca3af;font-size:10px;text-transform:uppercase;letter-spacing:0.04em;font-weight:500">'+d.label+'</div>'+
                '<div class="dark-text" style="font-size:12px;font-weight:500;line-height:1.3;word-break:break-word">'+group[d.key]+'</div>'+
                '</div>'
            ).join('');
        document.getElementById('nominatim-input').value=buildLocalityString(group);
        closeLocalitySearchResults();
        // Neither locality search auto-runs on group load anymore — the "already
        // georeferenced" side used to preload silently, but Nominatim can't (its usage
        // policy forbids firing on every page load, ~1 req/s max), so for consistency
        // both now only run when the user explicitly searches.

        var allGeoref = ungeorefTotal === 0 && georefOccurrences.length > 0;
        document.getElementById('occ-panel-label').textContent = allGeoref
            ? '{{ __("Georeferenced occurrences") }}'
            : '{{ __("Occurrences without coordinates") }}';
        document.getElementById('occ-panel-hint').style.display = allGeoref ? 'none' : '';
        document.getElementById('occ-select-controls').classList.add('hidden');

        var countLabel = allGeoref
            ? georefOccurrences.length + ' {{ __("with GBIF coordinates") }}'
            : ungeorefTotal + (ungeorefTotal > occurrences.length ? ' {{ __("total, showing") }} '+occurrences.length : '');
        document.getElementById('occurrence-count').textContent = countLabel;

        const clusterColors = ['#3b82f6','#f97316','#a855f7','#06b6d4','#22c55e','#ec4899','#eab308','#6366f1','#14b8a6','#f43f5e'];

        // has_suggestion badge: use suggestion color only if exactly one suggestion
        _hasSuggestionColor = (suggestions && suggestions.length === 1) ? clusterColors[0] : '#f59e0b';

        clearSuggestionLayers();

        // Place georef occurrences on map as read-only markers, one color per unique coord
        var _gbifCoordColors = {};
        var _gbifColorIdx = 0;
        georefOccurrences.forEach(function(o){
            if (!o.gbif_decimal_latitude) return;
            var key = parseFloat(o.gbif_decimal_latitude).toFixed(5)+','+parseFloat(o.gbif_decimal_longitude).toFixed(5);
            if (!_gbifCoordColors[key]) _gbifCoordColors[key] = clusterColors[_gbifColorIdx++ % clusterColors.length];
            var m = L.circleMarker([o.gbif_decimal_latitude, o.gbif_decimal_longitude],
                {radius:5,color:_gbifCoordColors[key],fillColor:_gbifCoordColors[key],fillOpacity:0.5,weight:1})
                .bindTooltip((o.scientific_name||o.gbif_occurrence_key||'')+'<br>'+parseFloat(o.gbif_decimal_latitude).toFixed(4)+', '+parseFloat(o.gbif_decimal_longitude).toFixed(4),{permanent:false})
                .addTo(map);
            window._suggestionLayers.push(m);
        });

        if (allGeoref) {
            // Left panel: simple message, occurrences accessible via "see list" on each card
            document.getElementById('occ-panel-label').textContent = '{{ __("Georeferenced occurrences") }}';
            document.getElementById('occ-panel-hint').style.display = 'none';
            document.getElementById('occurrences-list').innerHTML =
                '<p style="font-size:11px;color:#9ca3af;font-style:italic;padding:4px 0">' +
                georefOccurrences.length + ' {{ __("occurrence(s) already georeferenced by GBIF. See each card to browse them.") }}' +
                '</p>';
            document.getElementById('load-more-occ-btn').style.display = 'none';

            // Build per-coord occurrence ID lists for "see list" button
            var gbifCoordIds = {};
            var gbifCounts = {};
            georefOccurrences.forEach(function(o) {
                if (!o.gbif_decimal_latitude) return;
                var key = parseFloat(o.gbif_decimal_latitude).toFixed(5) + ',' + parseFloat(o.gbif_decimal_longitude).toFixed(5);
                if (!gbifCoordIds[key]) gbifCoordIds[key] = [];
                gbifCoordIds[key].push(o.id);
                gbifCounts[key] = (gbifCounts[key] || 0) + 1;
            });

            var gbifSeen = {};
            var gbifHtml = '';
            georefOccurrences.forEach(function(o) {
                if (!o.gbif_decimal_latitude) return;
                var key = parseFloat(o.gbif_decimal_latitude).toFixed(5) + ',' + parseFloat(o.gbif_decimal_longitude).toFixed(5);
                if (gbifSeen[key]) return;
                gbifSeen[key] = true;
                var cnt = gbifCounts[key];
                var ids = gbifCoordIds[key];
                var lat = parseFloat(o.gbif_decimal_latitude);
                var lng = parseFloat(o.gbif_decimal_longitude);
                var color = _gbifCoordColors[key] || clusterColors[0];
                var dot = '<span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:'+color+';flex-shrink:0;margin-top:2px"></span>';
                gbifHtml += '<div class="sugg-card" style="font-size:11px;border-radius:6px;padding:8px;margin-bottom:4px">' +
                    '<div style="display:flex;align-items:flex-start;gap:4px">' + dot +
                    '<div style="flex:1">' +
                    '<div style="display:flex;justify-content:space-between">' +
                    '<span class="dark-text" style="font-weight:500">' + lat.toFixed(5) + ', ' + lng.toFixed(5) + '</span>' +
                    '<span style="color:#9ca3af">'+cnt+' {{ __("occ.") }}</span>' +
                    '</div>' +
                    '<div style="display:flex;justify-content:flex-end;margin-top:4px;">' +
                    '<button onclick="openGbifOccPopup('+JSON.stringify(ids)+')" style="font-size:10px;color:#3b82f6;background:none;border:none;cursor:pointer;padding:0">'+cnt+' {{ __("occ.") }} · {{ __("see list") }} ↗</button>' +
                    '</div>' +
                    '<div style="display:flex;justify-content:space-between;margin-top:4px;color:#9ca3af">' +
                    '<span style="display:flex;align-items:center;gap:5px;">GBIF</span>' +
                    '<div style="display:flex;gap:8px"><span style="font-size:10px;color:#9ca3af;font-style:italic">{{ __("Georeferenced by GBIF") }}</span></div>' +
                    '</div>' +
                    '<div class="sugg-bar-bg" style="border-radius:4px;height:4px;margin-top:6px"><div style="background:'+color+';height:4px;border-radius:4px;width:100%"></div></div>' +
                    '<button onclick="previewSuggestion('+lat+','+lng+',0)" style="color:#3b82f6;background:none;border:none;cursor:pointer;font-size:10px;margin-top:4px;padding:0">'+TXT.previewMap+'</button>' +
                    '<div class="sugg-divider" style="display:flex;align-items:center;gap:6px;margin-top:6px;padding-top:6px;">' +
                    '<label style="display:flex;align-items:center;gap:5px;cursor:pointer;font-size:10px;color:#6b7280;">' +
                    '<input type="checkbox" id="correct-gbif-chk-'+key.replace(',','-')+'" onchange="toggleCorrectGbif('+JSON.stringify(ids)+',this.checked)" style="cursor:pointer;">' +
                    '{{ __("Correct") }} '+cnt+' {{ __("georef. occurrences") }}' +
                    '</label>' +
                    '</div>' +
                    '</div></div></div>';
            });
            document.getElementById('suggestions-list').innerHTML = gbifHtml ||
                '<p style="font-size:11px;color:#9ca3af;font-style:italic;padding:4px 0">{{ __("No coordinates available.") }}</p>';
        } else {
            renderOccurrenceRows(occurrences, false);
            updateLoadMoreBtn();
        }

        // Populate institution filter and show batch controls
        var instSel = document.getElementById('inst-filter');
        if (instSel) {
            var allOccs = occurrences || [];
            var instCodes = [];
            allOccs.forEach(function(o){ if (o.institution_code && instCodes.indexOf(o.institution_code) === -1) instCodes.push(o.institution_code); });
            instSel.innerHTML = '<option value="">{{ __("All institutions") }}</option>' +
                instCodes.map(function(c){ return '<option value="'+c+'">'+c+'</option>'; }).join('');
        }
        var ctrl = document.getElementById('occ-select-controls');
        if (ctrl && occurrences && occurrences.length > 0) ctrl.classList.remove('hidden');

        initVotingMode(suggestions);
        if (suggestions&&suggestions.length>0) {
            const colors=clusterColors;
            var pillBase = 'font-size:11px;padding:2px 10px;border-radius:999px;border:1px solid;cursor:pointer;font-weight:500;transition:background 0.15s,color 0.15s;';
            var sugHtml='';
            suggestions.forEach(function(s,i){
                var color=colors[i%colors.length];
                var c=L.circle([s.decimal_latitude,s.decimal_longitude],{radius:s.coordinate_uncertainty_m||1000,color:color,fillColor:color,fillOpacity:0.1,weight:2,dashArray:'6'}).addTo(map);
                var m=L.circleMarker([s.decimal_latitude,s.decimal_longitude],{radius:6,color:color,fillColor:color,fillOpacity:0.8,weight:2}).bindTooltip(parseFloat(s.decimal_latitude).toFixed(5)+', '+parseFloat(s.decimal_longitude).toFixed(5)+'<br>'+s.submitted_by+' · ±'+s.coordinate_uncertainty_m+'m · '+s.total_points+'pts',{permanent:false}).addTo(map);
                window._suggestionLayers.push(c,m);
                var pts=s.total_points||0;
                var markerPct=Math.min(100,Math.max(0,(pts+THRESHOLD)/(2*THRESHOLD)*100));
                var dot='<span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:'+color+';flex-shrink:0;margin-top:2px"></span>';
                var valButtons = IS_AUTH
                    ? (s.is_own
                        ? '<span style="font-size:10px;color:#9ca3af;font-style:italic">{{ __("Your submission") }}</span>'+
                          '<button onclick="deleteSuggestion('+s.id+')" class="delete-sug-btn" style="font-size:10px;padding:2px 8px;border-radius:999px;cursor:pointer;">{{ __("Delete") }}</button>'
                        : '<button id="agree-btn-'+s.id+'" onclick="toggleVote('+s.id+',\'agree\')" class="vote-agree-btn" style="'+pillBase+'">'+TXT.agree+'</button>'+
                          '<button id="disagree-btn-'+s.id+'" onclick="toggleVote('+s.id+',\'disagree\')" class="vote-disagree-btn" style="'+pillBase+'">'+TXT.disagree+'</button>')
                    : '<span style="color:#9ca3af;font-style:italic;font-size:10px">'+TXT.loginToVal+'</span>';
                var seeListRow = s.cluster_count > 0
                    ? '<div style="display:flex;justify-content:flex-end;margin-top:4px;">'+
                      '<button onclick="openOccPopup('+s.id+','+s.cluster_count+','+JSON.stringify(s.cluster_occurrence_ids)+')" style="font-size:10px;color:#3b82f6;background:none;border:none;cursor:pointer;padding:0;">'+s.cluster_count+' {{ __("occurrences") }} · {{ __("see list") }} ↗</button>'+
                      '</div>'
                    : '';
                var correctRow = s.cluster_count > 0
                    ? '<div class="sugg-divider" style="display:flex;align-items:center;gap:6px;margin-top:6px;padding-top:6px;">'+
                      '<label id="correct-label-'+s.id+'" style="display:flex;align-items:center;gap:5px;cursor:pointer;font-size:10px;color:#6b7280;">'+
                      '<input type="checkbox" id="correct-chk-'+s.id+'" onchange="toggleCorrectSuggestion('+s.id+',this.checked)" style="cursor:pointer;">'+
                      '{{ __("Correct") }} '+s.cluster_count+' {{ __("georef. occurrences") }}'+
                      '</label>'+
                      '</div>'
                    : '';
                sugHtml+='<div class="sugg-card" style="font-size:11px;border-radius:6px;padding:8px;margin-bottom:4px">'+
                    '<div style="display:flex;align-items:flex-start;gap:4px">'+dot+
                    '<div style="flex:1">'+
                    '<div style="display:flex;justify-content:space-between"><span class="dark-text" style="font-weight:500">'+parseFloat(s.decimal_latitude).toFixed(5)+', '+parseFloat(s.decimal_longitude).toFixed(5)+'</span><span style="color:#9ca3af">±'+s.coordinate_uncertainty_m+'m</span></div>'+
                    seeListRow+
                    '<div style="display:flex;justify-content:space-between;align-items:flex-start;margin-top:4px;color:#9ca3af"><span style="display:flex;align-items:center;gap:5px;flex-wrap:wrap;">'+s.submitted_by+(!s.is_system && s.georeference_remarks?'<span class="remarks-btn" data-remarks="'+s.georeference_remarks.replace(/"/g,'&quot;').replace(/'/g,'&#39;')+'" style="cursor:pointer;font-size:9px;font-weight:600;padding:1px 5px;border-radius:3px;background:#fef3c7;color:#92400e;border:1px solid #fcd34d;white-space:nowrap;flex-shrink:0;">remarks</span>':'')+'</span><div style="display:flex;gap:8px;flex-shrink:0;margin-left:4px;">'+valButtons+'</div></div>'+
                    '<div onclick="showVotesPopup('+s.id+',event)" style="cursor:pointer;position:relative;height:6px;border-radius:4px;margin-top:6px;background:linear-gradient(to right,#b91c1c,#f59e0b,#15803d);" class="sugg-bar-bg">'+
                      '<div style="position:absolute;top:0;height:100%;width:2px;background:rgba(0,0,0,0.5);transform:translateX(-50%);left:'+markerPct+'%;pointer-events:none;"></div>'+
                    '</div>'+
                    '<div style="font-size:9px;color:#9ca3af;margin-top:2px;text-align:right">'+(pts>0?'+':'')+pts+' / '+THRESHOLD+'</div>'+
                    '<button onclick="previewSuggestion('+s.decimal_latitude+','+s.decimal_longitude+','+s.coordinate_uncertainty_m+')" style="color:#3b82f6;background:none;border:none;cursor:pointer;font-size:10px;margin-top:4px;padding:0">'+TXT.previewMap+'</button>'+
                    correctRow+
                    '</div></div></div>';
            });
            document.getElementById('suggestions-list').innerHTML=sugHtml;
            // Show dismiss button only when all pending suggestions are system-generated
            var dismissRow = document.getElementById('dismiss-system-row');
            if (dismissRow) {
                var allSystem = suggestions.every(function(s){ return s.is_system; });
                dismissRow.style.display = (allSystem && _ungeorefTotal === 0) ? '' : 'none';
            }
            renderVoteButtonStates();
            document.querySelectorAll('.remarks-btn').forEach(function(btn){
                btn.addEventListener('click', function(e){
                    e.stopPropagation();
                    var existing = document.getElementById('remarks-popup');
                    if (existing) existing.remove();
                    var popup = document.createElement('div');
                    popup.id = 'remarks-popup';
                    popup.style.cssText = 'position:fixed;z-index:9999;background:#fffbeb;border:1px solid #fcd34d;border-radius:6px;padding:8px 10px;font-size:11px;color:#78350f;max-width:240px;box-shadow:0 4px 12px rgba(0,0,0,0.15);line-height:1.5;';
                    popup.textContent = btn.dataset.remarks;
                    document.body.appendChild(popup);
                    var r = btn.getBoundingClientRect();
                    popup.style.left = Math.min(r.left, window.innerWidth - popup.offsetWidth - 8) + 'px';
                    popup.style.top  = (r.bottom + 4) + 'px';
                    var close = function(){ popup.remove(); document.removeEventListener('click', close); };
                    setTimeout(function(){ document.addEventListener('click', close); }, 0);
                });
            });
        } else if (!allGeoref) {
            document.getElementById('suggestions-list').innerHTML='<p style="font-size:11px;color:#9ca3af;font-style:italic;padding:4px 0">{{ __("No suggestions yet for this group.") }}</p>';
            var _dr = document.getElementById('dismiss-system-row'); if (_dr) _dr.style.display = 'none';
        }

        // Restore user's previous submission if present
        var ownSugg = suggestions ? suggestions.find(function(s){ return s.is_own; }) : null;
        if (ownSugg) {
            georefMode = 'new';
            document.getElementById('lat-input').value = parseFloat(ownSugg.decimal_latitude).toFixed(7);
            document.getElementById('lng-input').value = parseFloat(ownSugg.decimal_longitude).toFixed(7);
            if (ownSugg.coordinate_uncertainty_m) document.getElementById('uncertainty-input').value = ownSugg.coordinate_uncertainty_m;
            if (ownSugg.georeference_remarks) document.getElementById('remarks-input').value = ownSugg.georeference_remarks;
            var modeBtn = document.getElementById('mode-toggle-btn');
            var modeWrap = document.getElementById('mode-toggle-wrap');
            var mapHint = document.getElementById('map-click-hint');
            if (_currentSuggestions.some(function(s){ return !s.is_own; })) {
                if (modeWrap) modeWrap.style.display = 'block';
                if (modeBtn) modeBtn.textContent = '← {{ __("Back to voting") }}';
            }
            if (mapHint) mapHint.style.display = 'block';
            placeMarker(parseFloat(ownSugg.decimal_latitude), parseFloat(ownSugg.decimal_longitude));
            updateSubmitBtn();
        }

        renderComments(comments||[]);
        renderSimilarGroups(similarGroups||[]);
        updateMobileBar(group, (suggestions||[]).length);
        var mab=document.getElementById('mob-action-bar'); if(mab) mab.classList.add('mob-loaded');
        var mrb=document.getElementById('mob-right-bar'); if(mrb) mrb.classList.add('mob-loaded');

// Always zoom to the group's administrative area for geographic context (county → state → country).
// Existing suggestion markers remain visible on the map but do not drive the initial viewport,
// since they may be incorrect and would mislead the user about the expected location.
window._groupAdminBBox = null; // reset per group; used by the out-of-area sanity check on submit
window._groupCountryBBox = null; // country-level fallback bbox, looser check
window._groupMunicipalityBBox = null; // finest-grained bbox, softest check
// Nominatim answers can arrive seconds later (1 req/s limit, up to 6 chained queries), after
// the user has moved on. A late answer from the previous group used to overwrite the bboxes
// just reset above — so a point at Etang Saumâtre was checked against Nord-Ouest and blocked
// as "far outside the expected area" — and also jumped the map there. Only the answers of the
// group still on screen are applied.
var _bboxGen = window._groupBBoxGen = (window._groupBBoxGen || 0) + 1;
function _bboxStale() { return _bboxGen !== window._groupBBoxGen; }
(function zoomToGroup() {
    const county = group.county;
    const prov   = group.state_province;
    const cc     = group.country_code;
    const muni   = group.municipality;
    const ccParam = cc ? '&countrycodes='+cc.toLowerCase() : '';

    // Fetch municipality bbox independently — finest-grained sanity check on submit
    if (muni) {
        const muniQuery = 'city='+encodeURIComponent(muni)+(prov ? '&state='+encodeURIComponent(prov) : '');
        fetch('https://nominatim.openstreetmap.org/search?'+muniQuery+ccParam+'&format=json&limit=1&polygon_geojson=0', {headers:{'Accept-Language':'en'}})
            .then(r=>r.json()).then(res=>{
                if (_bboxStale() || !res.length) return;
                const bb = res[0].boundingbox;
                window._groupMunicipalityBBox = [parseFloat(bb[0]),parseFloat(bb[1]),parseFloat(bb[2]),parseFloat(bb[3])];
            }).catch(()=>{});
    }

    const queries = [];
    if (county && prov) queries.push('county='+encodeURIComponent(county)+'&state='+encodeURIComponent(prov));
    if (county && prov) queries.push('city='+encodeURIComponent(county)+'&state='+encodeURIComponent(prov));
    // Free-text search before the unconstrained (no-state) structured fallbacks below —
    // those are dangerous for a name like "Pico" (an island, not an official county/city),
    // where a structured "city=Pico" with no state ends up matching an unrelated village
    // on the Portuguese mainland instead of the actual island in the Açores. Nominatim's
    // free-text search handles informal/non-administrative names (islands, colloquial
    // locality names) far better than the structured county=/city= params.
    if (county && prov) queries.push('q='+encodeURIComponent(county+', '+prov));
    if (county)         queries.push('county='+encodeURIComponent(county));
    if (county)         queries.push('city='+encodeURIComponent(county));
    if (prov)           queries.push('state='+encodeURIComponent(prov));

    // Fetch the country-level bbox independently — used as a looser fallback check
    // even when the finer county/state query below succeeds or fails.
    if (cc) {
        fetch('https://nominatim.openstreetmap.org/search?country='+encodeURIComponent(cc)+'&format=json&limit=1&polygon_geojson=0', {headers:{'Accept-Language':'en'}})
            .then(r=>r.json()).then(res=>{
                if (_bboxStale() || !res.length) return;
                const bb = res[0].boundingbox;
                window._groupCountryBBox = [parseFloat(bb[0]),parseFloat(bb[1]),parseFloat(bb[2]),parseFloat(bb[3])];
            }).catch(()=>{});
    }

    if (!queries.length) {
        // Fall back to suggestion bounds if no admin area available
        if (window._suggestionLayers && window._suggestionLayers.length > 0) {
            var bounds = L.featureGroup(window._suggestionLayers).getBounds();
            if (bounds.isValid()) map.fitBounds(bounds, {maxZoom: 13, padding:[30,30]});
        }
        return;
    }
    function tryNext(i) {
        if (_bboxStale()) return;
        if (i >= queries.length) {
            // All admin queries failed — fall back to suggestion bounds
            if (window._suggestionLayers && window._suggestionLayers.length > 0) {
                var bounds = L.featureGroup(window._suggestionLayers).getBounds();
                if (bounds.isValid()) map.fitBounds(bounds, {maxZoom: 13, padding:[30,30]});
            }
            return;
        }
        fetch('https://nominatim.openstreetmap.org/search?'+queries[i]+ccParam+'&format=json&limit=1&polygon_geojson=0', {headers:{'Accept-Language':'en'}})
            .then(r=>r.json()).then(res=>{
                if (_bboxStale()) return;
                if (!res.length) { tryNext(i+1); return; }
                const bb = res[0].boundingbox;
                window._groupAdminBBox = [parseFloat(bb[0]),parseFloat(bb[1]),parseFloat(bb[2]),parseFloat(bb[3])];
                map.fitBounds([[parseFloat(bb[0]),parseFloat(bb[2])],[parseFloat(bb[1]),parseFloat(bb[3])]],{maxZoom:13,padding:[20,20]});
            }).catch(()=>tryNext(i+1));
    }
    tryNext(0);
})();
    }

    function renderComments(comments) {
        document.getElementById('comments-list').innerHTML=comments.map(function(c){
            // The author name had no colour of its own, so on the dark georef layout it inherited
            // black and was unreadable on the dark panel (reported by a user as "I can't see who
            // commented"). Explicit light/dark colours; text is escaped (body is user input).
            return '<div class="border-b border-gray-100 dark:border-gray-700" style="font-size:11px;padding-bottom:4px"><span class="font-medium text-gray-800 dark:text-gray-100">'+escHtml(c.user_name)+'</span><span class="text-gray-400 dark:text-gray-400" style="margin-left:4px">'+escHtml(c.created_at)+'</span><p class="text-gray-600 dark:text-gray-300" style="margin-top:2px">'+escHtml(c.body)+'</p></div>';
        }).join('');
    }
    var _previewMarker = null;
    function previewSuggestion(lat,lng,unc) {
        if(marker){map.removeLayer(marker);marker=null;} if(circle){map.removeLayer(circle);circle=null;} if(radiusHandle){map.removeLayer(radiusHandle);radiusHandle=null;}
        if(_previewMarker){map.removeLayer(_previewMarker);_previewMarker=null;}
        _previewMarker = L.circleMarker([lat,lng],{radius:6,color:'#3b82f6',fillColor:'#3b82f6',fillOpacity:0.8,weight:2}).addTo(map);
        if(unc) {
            circle=L.circle([lat,lng],{radius:unc,color:'#3b82f6',fillColor:'#3b82f6',fillOpacity:0.1,weight:2,dashArray:'6'}).addTo(map);
            map.fitBounds(circle.getBounds(),{padding:[30,30]});
        } else {
            map.flyTo([lat,lng],12);
        }
    }
    function validateSuggestion(id, vote, hasCompeting) {
        const url = (vote === 'agree' && hasCompeting)
            ? APP_URL+'/georef/agree-with/'+id
            : APP_URL+'/georef/validate/'+id;
        const body = vote === 'agree' && hasCompeting ? '{}' : JSON.stringify({vote});

        fetch(url, {method:'POST', headers:{'X-CSRF-TOKEN':CSRF,'Content-Type':'application/json','Accept':'application/json'}, body})
            .then(r=>r.json())
            .then(d => {
                if (!d.success) return;
                if (vote === 'agree' || !hasCompeting) {
                    loadNextGroup();
                } else {
                    if (currentGroup) loadGroup(currentGroup.id);
                }
            });
    }
    // Returns 'country'|'admin'|'municipality'|null — how far outside the expected
    // administrative area the point is, using padded bounding boxes fetched when the
    // group loaded. Checked broadest-first: a country-level miss is more severe/
    // informative than flagging the finer municipality boundary too.
    function checkOutOfArea(lat, lng) {
        function outside(bbox, padFrac, padMinDeg) {
            var latPad = Math.max(padMinDeg, (bbox[1]-bbox[0]) * padFrac);
            var lngPad = Math.max(padMinDeg, (bbox[3]-bbox[2]) * padFrac);
            return lat < bbox[0]-latPad || lat > bbox[1]+latPad || lng < bbox[2]-lngPad || lng > bbox[3]+lngPad;
        }
        if (window._groupCountryBBox && outside(window._groupCountryBBox, 0.15, 0.5)) return 'country';
        if (window._groupAdminBBox && outside(window._groupAdminBBox, 0.5, 0.3)) return 'admin';
        if (window._groupMunicipalityBBox && outside(window._groupMunicipalityBBox, 0.8, 0.15)) return 'municipality';
        return null;
    }
    // An area name without the words that vary between sources ("Dept. du Sud" = "Sud Department").
    function plainAreaName(name) {
        return String(name||'').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g,'')
            .replace(/\b(department|departement|dept|province|district|county|state|region|of|the|du|de)\b/g,' ')
            .replace(/[.,'’]/g,' ').replace(/\s+/g,' ').trim();
    }

    // The point is outside the area the locality record names. Rather than demanding that remarks
    // be typed, offer one describing the mismatch: editable, and may be cleared. It is stored with
    // the georeference, so it is written in English whatever the interface language.
    function askAreaRemark(level, pos, message, onSubmit) {
        var dlg = document.getElementById('area-dialog');
        var text = document.getElementById('area-dialog-text');
        var county = currentGroup.county, state = currentGroup.state_province, muni = currentGroup.municipality;
        var cc = (currentGroup.country_code||'').toUpperCase();
        var recorded;
        if (level==='country') {
            var countryName = cc;
            try { countryName = new Intl.DisplayNames(['en'], {type:'region'}).of(cc); } catch (e) {}
            recorded = 'country ' + countryName;
        } else if (level==='municipality') {
            recorded = 'municipality ' + muni;
        } else {
            recorded = [county ? 'county ' + county : '', state ? 'state/province ' + state : ''].filter(Boolean).join(', ');
        }
        var prefix = 'Locality record says ' + recorded + '; the georeferenced point ';
        var edited = false;
        var token = dlg._token = (dlg._token||0) + 1;

        text.value = prefix + 'falls outside it.';
        text.oninput = function(){ edited = true; };
        document.getElementById('area-dialog-msg').textContent = message;
        document.getElementById('area-dialog-cancel').onclick = function(){ dlg.close(); };
        document.getElementById('area-dialog-ok').onclick = function(){
            document.getElementById('remarks-input').value = text.value.trim();
            dlg.close();
            onSubmit();
        };
        dlg.showModal();

        // Name the place where the point actually is, unless the text was edited meanwhile.
        fetch('https://nominatim.openstreetmap.org/reverse?format=json&zoom=10&accept-language=en&lat='+pos.lat+'&lon='+pos.lng)
            .then(r=>r.json()).then(function(res){
                var a = res.address;
                if (!a || token !== dlg._token || edited || !dlg.open) return;
                var region = a.state || a.state_district || a.region;
                var place = a.city || a.town || a.village || a.municipality || a.hamlet;
                var found, sameName;
                if (level==='country') {
                    found = [region, a.country];
                    sameName = (a.country_code||'').toUpperCase() === cc;
                } else if (level==='municipality') {
                    found = [place, region];
                    sameName = plainAreaName(place) === plainAreaName(muni);
                } else {
                    found = [county ? a.county : '', region];
                    sameName = county ? plainAreaName(a.county) === plainAreaName(county)
                                      : plainAreaName(region) === plainAreaName(state);
                }
                // Same name as the record: the area we compared against was looked up wrongly,
                // so there is no mismatch to describe.
                if (sameName) { text.value = ''; return; }
                found = found.filter(Boolean).join(', ');
                if (found) text.value = (prefix + 'is in ' + found + '.').slice(0, 1000);
            }).catch(function(){});
    }

    document.getElementById('submit-btn').addEventListener('click',function(){ submitGeoref(this, false); });
    function submitGeoref(btn, areaChecked){
        if(!currentGroup)return;

        if (!areaChecked && georefMode==='new' && marker) {
            var pos=marker.getLatLng();
            var farLevel = checkOutOfArea(pos.lat, pos.lng);
            if (farLevel && !document.getElementById('remarks-input').value.trim()) {
                var msg = farLevel==='country'
                    ? {!! json_encode(__('This point looks far outside the expected country. Please double-check the coordinates, or explain in Remarks if the locality description is misleading.')) !!}
                    : farLevel==='admin'
                    ? {!! json_encode(__('This point looks far outside the expected area (county/state). Please double-check the coordinates, or explain in Remarks if the locality description is misleading.')) !!}
                    : {!! json_encode(__('This point looks far outside the expected municipality. Please double-check the coordinates, or explain in Remarks if the locality description is misleading.')) !!};
                askAreaRemark(farLevel, pos, msg, function(){ submitGeoref(btn, true); });
                return;
            }
        }

        if (georefMode==='new' && marker && !confirmUncorrected(marker.getLatLng())) return;

        btn.disabled=true;
        btn.innerHTML='<svg class="animate-spin inline w-4 h-4 mr-1" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"></path></svg>{{ __("Submitting...") }}';

        // Send the votes that are new or changed. Guests have none to send (choosing a new point
        // marks the others as disagreed for them too), and nobody votes on their own suggestion.
        // An unchanged agree is re-sent only to carry ticked correction boxes.
        var voteIds = !IS_AUTH ? [] : Object.keys(pendingVotes).filter(function(id){
            var s = _currentSuggestions.find(function(x){ return x.id == id; });
            if (!s || s.is_own) return false;
            return s.my_vote !== pendingVotes[id] || (pendingVotes[id] === 'agree' && correctionIds().length > 0);
        });
        // The agree goes last and one request at a time: /agree-with disagrees with the other
        // suggestions itself, and in parallel the two raced to create the same vote.
        voteIds.sort(function(a,b){ return (pendingVotes[a]==='agree') - (pendingVotes[b]==='agree'); });
        function sendVote(id) {
            var vote = pendingVotes[id];
            var hasCompeting = _currentSuggestions.length > 1;
            var url = (vote==='agree' && hasCompeting) ? APP_URL+'/georef/agree-with/'+id : APP_URL+'/georef/validate/'+id;
            var bodyObj = (vote==='agree' && hasCompeting) ? {} : {vote: vote};
            if (vote === 'agree') bodyObj.correct_occurrence_ids = correctionIds();
            return fetch(url,{method:'POST',headers:{'X-CSRF-TOKEN':CSRF,'Content-Type':'application/json','Accept':'application/json'},body:JSON.stringify(bodyObj)})
                .then(r=>r.json())
                .then(function(d){ if (!d.success) throw new Error(d.message); });
        }

        voteIds.reduce(function(done,id){ return done.then(function(){ return sendVote(id); }); }, Promise.resolve()).then(function(){
            var simIds=Array.from(document.querySelectorAll('.similar-group-cb:checked')).map(function(c){return parseInt(c.dataset.id,10);});
            // If new point mode and marker placed, submit georef (with similars)
            if(georefMode==='new' && marker){
                var excl=Array.from(document.querySelectorAll('.occurrence-checkbox:not(:checked)')).map(function(c){return c.value;});
                return fetch(APP_URL+'/georef/submit',{method:'POST',headers:{'X-CSRF-TOKEN':CSRF,'Content-Type':'application/json','Accept':'application/json'},
                    body:JSON.stringify({locality_group_id:currentGroup.id,decimal_latitude:document.getElementById('lat-input').value,decimal_longitude:document.getElementById('lng-input').value,coordinate_uncertainty_m:document.getElementById('uncertainty-input').value,georeference_remarks:document.getElementById('remarks-input').value,anon_name:document.getElementById('anon-name')?document.getElementById('anon-name').value:null,excluded_occurrence_ids:excl,correct_occurrence_ids:correctionIds(),similar_group_ids:simIds})})
                    .then(r=>r.json());
            }
            // If voted Agree on an existing suggestion and similars are checked, propagate to similars only
            var agreedId = Object.keys(pendingVotes).find(function(id){ return pendingVotes[id]==='agree'; });
            if(agreedId && simIds.length){
                var agreedSug = _currentSuggestions.find(function(s){ return s.id == agreedId; });
                if(agreedSug){
                    return fetch(APP_URL+'/georef/propagate-similar',{method:'POST',headers:{'X-CSRF-TOKEN':CSRF,'Content-Type':'application/json','Accept':'application/json'},
                        body:JSON.stringify({decimal_latitude:agreedSug.decimal_latitude,decimal_longitude:agreedSug.decimal_longitude,coordinate_uncertainty_m:agreedSug.coordinate_uncertainty_m,georeference_remarks:agreedSug.georeference_remarks||null,similar_group_ids:simIds})})
                        .then(r=>r.json());
                }
            }
            return {success:true};
        }).then(function(d){
            btn.innerHTML='{{ __("Submit") }}';
            if(!d||d.success){ if(d&&d.signup_prompt) showSignupPrompt(); loadNextGroup(); }
            else if(d.gone && currentGroup){ showGroupGone(currentGroup.id); }
            else submitFailed();
        }).catch(submitFailed);
        // A failed submission used to just re-enable the button, which looked like the
        // click had done nothing.
        function submitFailed(){
            btn.innerHTML='{{ __("Submit") }}';
            btn.disabled=false;
            alert({!! json_encode(__('Your georeference could not be submitted. Please try again in a moment.')) !!});
        }
    }
document.getElementById('skip-btn').addEventListener('click', loadNextGroup);
document.getElementById('hist-prev').addEventListener('click', function(e) {
    e.stopPropagation();
    if(historyIndex > 0) { historyIndex--; localStorage.setItem('georef_index', historyIndex); loadGroup(sessionHistory[historyIndex].id); updateHistoryNav(); }
});
document.getElementById('hist-next').addEventListener('click', function(e) {
    e.stopPropagation();
    if(historyIndex < sessionHistory.length - 1) { historyIndex++; localStorage.setItem('georef_index', historyIndex); loadGroup(sessionHistory[historyIndex].id); updateHistoryNav(); }
});

window.addEventListener('popstate', function(e) {
    if(e.state && e.state.groupId) loadGroup(e.state.groupId);
});

updateHistoryNav();
var urlParams = new URLSearchParams(window.location.search);
var urlGroupId = urlParams.get('group');
var urlGbifKey = urlParams.get('gbif');
var urlCountry = urlParams.get('country');
if (urlCountry) window._georefCountry = urlCountry.toUpperCase();
var urlDataset = urlParams.get('dataset');
if (urlDataset) {
    window._georefDataset = urlDataset;
    document.getElementById('dataset-filter-name').textContent = urlDataset;
    document.getElementById('dataset-filter-badge').style.display = 'flex';
}
document.getElementById('dataset-filter-clear').addEventListener('click', function() {
    window._georefDataset = '';
    document.getElementById('dataset-filter-badge').style.display = 'none';
    loadNextGroup();
});
// Project's badge text is server-rendered from $projectTitle (a bare id isn't
// self-descriptive like a dataset key), so JS here only needs to set the session
// variable and wire the clear button — the visible/hidden state already matches
// $projectTitle from the initial page render.
var urlProject = urlParams.get('project');
if (urlProject) window._georefProject = urlProject;
document.getElementById('project-filter-clear').addEventListener('click', function() {
    window._georefProject = '';
    document.getElementById('project-filter-badge').style.display = 'none';
    loadNextGroup();
});
document.getElementById('adhoc-filter-clear').addEventListener('click', function() {
    // Clears everything the popup can set — country and dataset are folded into this
    // same badge now (see advancedSearch().apply()), so clearing it needs to clear all
    // three, not just the criteria.
    window._georefAdhocCriteria = '';
    window._georefCountry = '';
    window._georefDataset = '';
    document.getElementById('adhoc-filter-badge').style.display = 'none';
    document.getElementById('dataset-filter-badge').style.display = 'none';
    loadNextGroup();
});
if(urlGbifKey) {
    loadByGbifKey(urlGbifKey);
} else if(urlGroupId) {
    var existingIdx = sessionHistory.findIndex(function(g){ return g.id === parseInt(urlGroupId); });
    if(existingIdx !== -1) { historyIndex = existingIdx; updateHistoryNav(); }
    loadGroup(parseInt(urlGroupId));
} else if(!urlCountry && !urlDataset && !urlProject && sessionHistory.length > 0 && historyIndex >= 0 && historyIndex < sessionHistory.length) {
    loadGroup(sessionHistory[historyIndex].id);
} else {
    function applyLocationAndLoad(loc) {
        var countryCode = loc && loc.country_code ? loc.country_code : null;
        // A project/dataset scope is an explicit choice of what to work on — the
        // visitor's IP-detected country has nothing to do with where a project's
        // specimens were actually collected (a "Darwin specimens" project has no reason
        // to contain anything from Portugal just because a visitor is browsing from
        // there), and combining them silently returned zero candidates forever, with
        // Skip unable to get out of it since every retry carried the same country.
        if (countryCode && !urlCountry && !urlDataset && !urlProject) {
            window._georefCountry = countryCode;
            var sel = document.getElementById('country-select');
            if (sel) {
                for (var i = 0; i < sel.options.length; i++) {
                    if (sel.options[i].value === countryCode) { sel.value = countryCode; break; }
                }
            }
        }
        if (loc && loc.lat && loc.lon) {
            map.setView([loc.lat, loc.lon], 6);
        }
        loadNextGroup();
    }

    // Cache country+coords in localStorage for 24h
    var cachedLoc = null;
    try {
        var raw = localStorage.getItem('georef_location');
        if (raw) {
            var parsed = JSON.parse(raw);
            if (parsed.ts && (Date.now() - parsed.ts) < 86400000) cachedLoc = parsed;
        }
    } catch(e) {}

    if (cachedLoc) {
        applyLocationAndLoad(cachedLoc);
    } else {
        var _bootTimer = setTimeout(function() { applyLocationAndLoad(null); }, 1500);
        fetch(APP_URL + '/georef/detect-location', { headers: {'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json'} })
            .then(r => r.json())
            .then(function(loc) {
                clearTimeout(_bootTimer);
                if (loc && loc.country_code) {
                    try { localStorage.setItem('georef_location', JSON.stringify({country_code: loc.country_code, lat: loc.lat, lon: loc.lon, ts: Date.now()})); } catch(e) {}
                }
                applyLocationAndLoad(loc || null);
            })
            .catch(function() { clearTimeout(_bootTimer); applyLocationAndLoad(null); });
    }
}

function loadByGbifKey(key) {
    // Strip full GBIF URLs to just the numeric key
    var match = key.match(/(\d{6,})/);
    if (match) key = match[1];
    clearPanel();
    // Only resolve the key to its locality group, then load that group exactly like
    // ?group=<id> does (loadGroup). This used to duplicate the loading/rendering code
    // with an outdated renderGroup() signature and a #gbif-error element that no
    // longer exists in the page, so every ?gbif= link failed with a JS error.
    fetch(APP_URL+'/georef/occurrence/'+encodeURIComponent(key), {headers:{'X-CSRF-TOKEN':CSRF,'Accept':'application/json'}})
    .then(function(r) {
        if (r.status === 404) { showOccurrenceNotFound(); return null; }
        if (!r.ok) { showGroupLoadError(); return null; }
        return r.json();
    })
    .then(function(data) {
        if (!data) return;                       // already handled above
        if (data.group && data.group.id) { loadGroup(data.group.id); }
        else { showOccurrenceNotFound(); }
    })
    .catch(function() { showGroupLoadError(); });
}


// ── Focus input ───────────────────────────────────────────────────────────
    window._georefFocus   = '{{ request("focus", "") }}';
    if (!urlCountry) window._georefCountry = '';

    var focusInput = document.getElementById('focus-input');
    var focusClear = document.getElementById('focus-clear');
    var focusHint  = document.getElementById('focus-hint');

    if (window._georefFocus) {
        focusInput.value = window._georefFocus;
        focusClear.style.display = 'block';
    }

    function applyFocus() {
        window._georefFocus = focusInput.value.trim();
        focusClear.style.display = window._georefFocus ? 'block' : 'none';
        focusHint.style.display = 'none';
        loadNextGroup();
    }

    var focusDropdown = document.getElementById('focus-dropdown');
    var _focusTimer = null;

    function hideFocusDropdown() { focusDropdown.style.display = 'none'; }

    function showFocusSuggestions(results) {
        if (!results.length) { hideFocusDropdown(); return; }
        focusDropdown.innerHTML = results.map(function(r) {
            return '<div class="focus-ac-item" data-label="'+r.label.replace(/"/g,'&quot;')+'" style="padding:6px 10px;cursor:pointer;font-size:11px;border-bottom:1px solid #f3f4f6;display:flex;justify-content:space-between;align-items:center;">' +
                '<span style="flex:1;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">'+r.label+'</span>' +
                '<span style="flex-shrink:0;color:#9ca3af;font-size:10px;margin-left:6px;">'+r.occ+' occ.</span>' +
                '</div>';
        }).join('');
        focusDropdown.querySelectorAll('.focus-ac-item').forEach(function(el) {
            el.addEventListener('mousedown', function(e) {
                e.preventDefault();
                focusInput.value = el.dataset.label;
                hideFocusDropdown();
                applyFocus();
            });
            el.addEventListener('mouseover', function() { el.style.background = '#f9fafb'; });
            el.addEventListener('mouseout',  function() { el.style.background = ''; });
        });
        focusDropdown.style.display = 'block';
    }

    focusInput.addEventListener('input', function() {
        clearTimeout(_focusTimer);
        var q = focusInput.value.trim();
        if (q.length < 2) { hideFocusDropdown(); return; }
        _focusTimer = setTimeout(function() {
            fetch(APP_URL+'/georef/search-focus-areas?q='+encodeURIComponent(q), {headers:{'Accept':'application/json'}})
                .then(r=>r.json()).then(showFocusSuggestions).catch(function(){});
        }, 250);
    });
    focusInput.addEventListener('keydown', function(e) {
        if (e.key === 'Enter') { hideFocusDropdown(); applyFocus(); }
        if (e.key === 'Escape') hideFocusDropdown();
    });
    focusInput.addEventListener('blur', function() {
        setTimeout(hideFocusDropdown, 150);
        if (focusInput.value.trim() !== window._georefFocus) applyFocus();
    });
    focusClear.addEventListener('click', function() {
        focusInput.value = '';
        window._georefFocus = '';
        focusClear.style.display = 'none';
        focusHint.style.display = 'none';
        hideFocusDropdown();
        loadNextGroup();
    });


        var commentSubmit=document.getElementById('comment-submit');
    if(commentSubmit){
        commentSubmit.addEventListener('click',function(){
            var body=document.getElementById('comment-input').value.trim();
            if(!body||!currentGroup)return;
            fetch(APP_URL+'/georef/comment',{method:'POST',headers:{'X-CSRF-TOKEN':CSRF,'Content-Type':'application/json','Accept':'application/json'},body:JSON.stringify({locality_group_id:currentGroup.id,body:body})})
            .then(r=>r.json()).then(d=>{if(d.success){document.getElementById('comment-input').value='';renderComments(d.comments);}});
        });
    }

    // ── Layout ────────────────────────────────────────────────────────────────
    function applyLayout() {
        var wrap       = document.getElementById('georef-wrap');
        var leftPanel  = document.getElementById('left-panel');
        var rightPanel = document.getElementById('right-panel');
        var mapDiv     = document.getElementById('map');
        if (window.innerWidth < 768) {
            wrap.style.flexDirection = 'column';
            if (leftPanel)  { leftPanel.style.width='100%';  leftPanel.style.height='auto'; leftPanel.style.maxHeight='30%'; leftPanel.style.borderRight='none'; leftPanel.style.borderBottom='1px solid #e5e7eb'; }
            if (rightPanel) { rightPanel.style.width='100%'; rightPanel.style.height='45%'; rightPanel.style.borderLeft='none'; rightPanel.style.borderTop='1px solid #e5e7eb'; }
            mapDiv.style.height='25%'; mapDiv.style.flex='none';
        } else {
            wrap.style.flexDirection = 'row';
            if (leftPanel)  { leftPanel.style.width='260px'; leftPanel.style.height='100%'; leftPanel.style.maxHeight=''; leftPanel.style.borderRight='1px solid #e5e7eb'; leftPanel.style.borderBottom=''; }
            if (rightPanel) { rightPanel.style.width='320px'; rightPanel.style.height='100%'; rightPanel.style.borderLeft='1px solid #e5e7eb'; rightPanel.style.borderTop=''; }
            mapDiv.style.height=''; mapDiv.style.flex='1';
        }
        map.invalidateSize();
    }
    applyLayout();
    window.addEventListener('resize', applyLayout);

document.getElementById('hist-float-btn').addEventListener('click', function(e) {
    e.stopPropagation();
    var list = document.getElementById('hist-list');
    if(list.style.display === 'none' || list.style.display === '') {
        list.style.display = 'block';
        list.innerHTML = sessionHistory.slice().reverse().map(function(g, i) {
            var realIndex = sessionHistory.length - 1 - i;
            var active = realIndex === historyIndex;
            return '<div onclick="historyGoto('+realIndex+')" style="padding:6px 10px;font-size:11px;cursor:pointer;border-bottom:1px solid #f3f4f6;background:'+(active?'#f0fdf4':'white')+'" onmouseover="this.style.background=\'#f0fdf4\'" onmouseout="this.style.background=\''+(active?'#f0fdf4':'white')+'\'">'+g.label+'</div>';
        }).join('') || '<div style="padding:8px 10px;font-size:11px;color:#9ca3af">{{ __("No history yet") }}</div>';
    } else {
        list.style.display = 'none';
    }
});

function historyGoto(index) {
    historyIndex = index;
    localStorage.setItem('georef_index', index);
    loadGroup(sessionHistory[index].id);
    document.getElementById('hist-list').style.display = 'none';
    updateHistoryNav();
}
document.addEventListener('click', function() {
    var list = document.getElementById('hist-list');
    if(list) list.style.display = 'none';
});

// ── Mobile panel toggles ──────────────────────────────────────────────────────
function mobileToggle(panel) {
    var left  = document.getElementById('left-panel');
    var spec  = document.getElementById('specimens-panel');
    var right = document.getElementById('right-panel');
    var btnInfo = document.getElementById('mob-btn-info');
    var btnSpec = document.getElementById('mob-btn-specimens');
    var btnSug  = document.getElementById('mob-btn-suggest');
    var active = '#16a34a', inactive = '#6b7280';
    var panels = [left, spec, right];
    var btns   = [btnInfo, btnSpec, btnSug];

    // Ensure occ-section lives in specimens-panel on mobile
    if (window.innerWidth <= 768) {
        var occSection = document.getElementById('occ-section');
        if (occSection && occSection.parentElement !== spec) spec.appendChild(occSection);
    }

    var target = panel === 'info' ? left : panel === 'specimens' ? spec : right;
    var targetBtn = panel === 'info' ? btnInfo : panel === 'specimens' ? btnSpec : btnSug;
    var opening = !target.classList.contains('mob-open');

    panels.forEach(function(p){ if(p) p.classList.remove('mob-open'); });
    btns.forEach(function(b){ if(b) b.style.color = inactive; });

    if (opening) {
        target.classList.add('mob-open');
        if (targetBtn) targetBtn.style.color = active;
        map.invalidateSize();
    }
}

// mobileToggle() moves #occ-section into the mobile specimens panel, which is display:none on
// desktop — so after narrowing the window and widening it again the specimens list stayed
// gone until a reload. Put it back in the left panel once the window is wide again.
(function () {
    var mq   = window.matchMedia('(min-width: 769px)');
    var occ  = document.getElementById('occ-section');
    var home = document.getElementById('left-panel');
    function restore() { if (mq.matches && occ && home && occ.parentElement !== home) home.appendChild(occ); }
    mq.addEventListener('change', restore);
})();

// Add swipe-down-to-close for all 3 mobile panels
(function addSwipeClose() {
    ['left-panel','specimens-panel','right-panel'].forEach(function(id) {
        var el = document.getElementById(id);
        if (!el) return;
        var startY = 0, dragging = false;
        el.addEventListener('touchstart', function(e) {
            startY = e.touches[0].clientY; dragging = true;
        }, {passive:true});
        el.addEventListener('touchmove', function(e) {
            if (!dragging) return;
            var dy = e.touches[0].clientY - startY;
            if (dy > 0) el.style.transform = 'translateY('+dy+'px)';
        }, {passive:true});
        el.addEventListener('touchend', function(e) {
            if (!dragging) return;
            dragging = false;
            var dy = e.changedTouches[0].clientY - startY;
            el.style.transform = '';
            if (dy > 60) {
                el.classList.remove('mob-open');
                ['mob-btn-info','mob-btn-specimens','mob-btn-suggest'].forEach(function(bid){
                    var b = document.getElementById(bid); if(b) b.style.color='#6b7280';
                });
            }
        }, {passive:true});
    });
})();

// Keeps --mob-loc-h equal to the collapsed bar's height so the history/help/search controls
// sit right below it. While expanded the bar overlays them instead of pushing them down.
function mobSyncLocality() {
    var bar  = document.getElementById('mob-locality-bar');
    var el   = document.getElementById('mob-locality-text');
    var chev = document.getElementById('mob-locality-chevron');
    if (!bar || !el) return;
    var open = bar.classList.contains('mob-loc-open');
    if (chev) chev.style.display = (open || el.scrollHeight > el.clientHeight + 1) ? 'block' : 'none';
    if (!open) document.documentElement.style.setProperty('--mob-loc-h', bar.offsetHeight + 'px');
}

function mobToggleLocality() {
    var bar = document.getElementById('mob-locality-bar');
    if (!bar) return;
    bar.classList.toggle('mob-loc-open');
    mobSyncLocality();
}

(function () {
    var bar = document.getElementById('mob-locality-bar');
    if (bar && window.ResizeObserver) new ResizeObserver(mobSyncLocality).observe(bar);
    window.addEventListener('resize', mobSyncLocality);
})();

function updateMobileBar(group, suggestionCount) {
    // Build locality text for thin bar
    var parts = [];
    if (group.verbatim_locality) parts.push(group.verbatim_locality);
    if (group.municipality && !parts.join(' ').toLowerCase().includes((group.municipality||'').toLowerCase())) parts.push(group.municipality);
    if (group.county       && !parts.join(' ').toLowerCase().includes((group.county||'').toLowerCase()))       parts.push(group.county);
    if (group.state_province) parts.push(group.state_province);
    if (group.country_code)   parts.push(group.country_code);
    var text = parts.join(', ') || '—';

    var el = document.getElementById('mob-locality-text');
    if (el) el.textContent = text;

    var spinner = document.getElementById('mob-locality-spinner');
    if (spinner) spinner.style.display = 'none';
    mobSyncLocality();

    // Suggestion badge on Georef button
    var badge = document.getElementById('mob-sugg-badge');
    if (badge) {
        badge.style.display = suggestionCount > 0 ? 'inline-block' : 'none';
        if (suggestionCount > 0) badge.textContent = suggestionCount > 9 ? '9+' : suggestionCount;
    }

    // Specimens badge (occurrence count)
    var occBadge = document.getElementById('mob-occ-badge');
    var occCount = document.getElementById('occurrence-count');
    if (occBadge && occCount) {
        var n = parseInt(occCount.textContent) || 0;
        occBadge.style.display = n > 0 ? 'inline-block' : 'none';
        if (n > 0) occBadge.textContent = n > 99 ? '99+' : n;
    }

    // Show right bar (Skip/Submit)
    var rb = document.getElementById('mob-right-bar');
    if (rb) rb.classList.add('mob-loaded');
}

function mobSkip() {
    var el = document.getElementById('mob-locality-text');
    if (el) el.textContent = '';
    var skipBar = document.getElementById('mob-locality-bar');
    if (skipBar) skipBar.classList.remove('mob-loc-open');
    var spinner = document.getElementById('mob-locality-spinner');
    if (spinner) spinner.style.display = 'inline-flex';
    mobSyncLocality();
    // Close any open panel
    ['left-panel','specimens-panel','right-panel'].forEach(function(id){
        var p = document.getElementById(id); if(p) p.classList.remove('mob-open');
    });
    loadNextGroup();
}

function deleteSuggestion(id) {
    if (!confirm('{{ __("Delete your georeferencing suggestion? This cannot be undone.") }}')) return;
    fetch(APP_URL+'/georef/suggestion/'+id, {
        method: 'DELETE',
        headers: {'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json'}
    }).then(r => r.json()).then(d => {
        if (d.success) {
            location.reload();
        } else {
            alert(d.message || '{{ __("Could not delete the suggestion.") }}');
        }
    }).catch(() => alert('{{ __("Could not delete the suggestion.") }}'));
}

var _dismissBtn = document.getElementById('dismiss-system-btn');
if (_dismissBtn) {
    _dismissBtn.addEventListener('click', function() {
        if (!currentGroup) return;
        if (!confirm('{{ __("No conflict — dismiss all system suggestions for this group?") }}')) return;
        fetch(APP_URL+'/georef/group/'+currentGroup.id+'/dismiss-system-suggestions', {
            method: 'POST',
            headers: {'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json'}
        }).then(function(r){ return r.json(); }).then(function(d) {
            if (d.success) loadNextGroup();
            else if (d.error) alert(d.error);
        });
    });
}

document.getElementById('share-btn').addEventListener('click', function() {
    if(!currentGroup) return;
    var url = APP_URL + '/georef?group=' + currentGroup.id;
    navigator.clipboard.writeText(url).then(function() {
        var btn = document.getElementById('share-btn');
        var orig = btn.innerHTML;
        btn.innerHTML = '✓';
        setTimeout(function(){ btn.innerHTML = orig; }, 2000);
    }).catch(function() {
        prompt('Copy this link:', APP_URL + '/georef?group=' + currentGroup.id);
    });
});
    </script>

    <script>
    // ── Tutorial ──────────────────────────────────────────────────────────────
    var TUT_STEPS = [
        {
            sel: '',
            title: {!! json_encode(__('Welcome to Georeferencer!')) !!},
            text: {!! json_encode(__('This quick tutorial walks you through the main tools. You can reopen it at any time by clicking the ? Help button in the top-right corner of the map.')) !!},
            pos: 'bottom'
        },
        {
            sel: '#focus-input',
            title: {!! json_encode(__('Focus Area')) !!},
            text: {!! json_encode(__('Type a place name, region or country to narrow down which localities appear. Leave empty for a random global selection.')) !!},
            pos: 'right'
        },
        {
            sel: '#occurrence-info',
            title: {!! json_encode(__('Locality Data')) !!},
            text: {!! json_encode(__('This is the written locality description from the specimen label — the text you\'ll interpret to place a point on the map.')) !!},
            pos: 'right'
        },
        {
            sel: '#nominatim-input',
            title: {!! json_encode(__('Location Search')) !!},
            text: {!! json_encode(__('Type a place name and press Enter (or 🔍) to search OpenStreetMap. Selecting a result automatically centres the map and places the marker — a great starting point when the locality name is recognisable.')) !!},
            pos: 'left'
        },
        {
            sel: '#map',
            title: {!! json_encode(__('Place a point')) !!},
            text: {!! json_encode(__('Click anywhere on the map to drop a marker. Drag it to adjust. The coordinates fill in automatically on the right. The uncertainty circle shows the precision — drag its edge to resize it.')) !!},
            pos: 'left'
        },
        {
            sel: '#occurrences-list',
            title: {!! json_encode(__('Specimens')) !!},
            text: {!! json_encode(__('These are all the specimens that share this locality description. Check or uncheck them to include or exclude individual records from your georeference.')) !!},
            pos: 'right'
        },
        {
            sel: '#existing-suggestions',
            title: {!! json_encode(__('Existing Suggestions')) !!},
            text: {!! json_encode(__('If someone has already submitted coordinates, you can agree with their suggestion (adding your vote) or submit a competing one if you disagree.')) !!},
            pos: 'left'
        },
        {
            sel: '#remarks-input',
            title: {!! json_encode(__('Remarks')) !!},
            text: {!! json_encode(__('Add a note explaining your georeferencing decision — especially useful for ambiguous or difficult localities. This will be stored with your suggestion.')) !!},
            pos: 'left'
        },
        {
            sel: '#discussion-section',
            title: {!! json_encode(__('Discussion')) !!},
            text: {!! json_encode(__('Use the comment box to discuss with the community if you\'re uncertain. Other georefencers can reply and help reach a consensus.')) !!},
            pos: 'left'
        },
        {
            sel: '#submit-btn',
            title: {!! json_encode(__('Submit')) !!},
            text: {!! json_encode(__('When you\'re satisfied with the point and uncertainty radius, click Submit to save your georeferencing suggestion.')) !!},
            pos: 'top'
        },
        {
            sel: '#skip-btn',
            title: {!! json_encode(__('Skip')) !!},
            text: {!! json_encode(__('Not sure about this locality? Skip it — you\'ll move on to the next one. Skipped localities may appear again later.')) !!},
            pos: 'top'
        },
    ];

    var _tutIdx = 0;

    function tutStart() {
        _tutIdx = 0;
        document.getElementById('tut-overlay').style.display = 'block';
        tutRender();
    }

    function tutEnd() {
        document.getElementById('tut-overlay').style.display = 'none';
        try { localStorage.setItem('georef_tutorial_done', '1'); } catch(e) {}
    }

    function tutStep(dir) {
        _tutIdx = Math.max(0, Math.min(TUT_STEPS.length - 1, _tutIdx + dir));
        tutRender();
    }

    function tutIsMobile() { return window.innerWidth <= 768; }

    function videoOpen() {
        const modal = document.getElementById('video-modal');
        document.getElementById('video-iframe').src = 'https://player.vimeo.com/video/1203384672?autoplay=1&badge=0&player_id=0&app_id=58479';
        modal.style.display = 'flex';
        document.body.style.overflow = 'hidden';
    }

    function videoClose() {
        document.getElementById('video-modal').style.display = 'none';
        document.getElementById('video-iframe').src = '';
        document.body.style.overflow = '';
    }

    document.addEventListener('keydown', function(e) { if (e.key === 'Escape') videoClose(); });

    function tutRender() {
        var step  = TUT_STEPS[_tutIdx];
        var el    = step.sel ? document.querySelector(step.sel) : null;
        var mobile = tutIsMobile();

        // update text
        document.getElementById('tut-step-label').textContent = {!! json_encode(__('Step')) !!} + ' ' + (_tutIdx + 1) + ' ' + {!! json_encode(__('of')) !!} + ' ' + TUT_STEPS.length;
        document.getElementById('tut-title').textContent = step.title;
        document.getElementById('tut-text').textContent  = step.text;
        document.getElementById('tut-prev').style.visibility = _tutIdx === 0 ? 'hidden' : 'visible';
        var nextBtn = document.getElementById('tut-next');
        nextBtn.textContent = _tutIdx === TUT_STEPS.length - 1 ? 'Done ✓' : 'Next →';
        nextBtn.onclick = _tutIdx === TUT_STEPS.length - 1 ? tutEnd : function() { tutStep(1); };

        // dots
        document.getElementById('tut-dots').innerHTML = TUT_STEPS.map(function(_, i) {
            return '<div style="width:6px;height:6px;border-radius:50%;background:' + (i === _tutIdx ? '#16a34a' : '#e5e7eb') + ';"></div>';
        }).join('');

        var spot = document.getElementById('tut-spot');
        var card = document.getElementById('tut-card');

        var vw = window.innerWidth, vh = window.innerHeight;
        if (mobile || !el) {
            // No spotlight — place spot off-screen so its box-shadow still dims the background
            spot.style.display = 'block';
            spot.style.left = '-9999px'; spot.style.top = '0';
            spot.style.width = '1px';    spot.style.height = '1px';
            // Card centered on screen
            var cw = Math.min(300, vw - 24);
            card.style.width = cw + 'px';
            card.style.left  = Math.round((vw - cw) / 2) + 'px';
            card.style.top   = Math.round(vh * 0.3) + 'px';
        } else {
            // Desktop: spotlight + positioned tooltip
            var pad = 6;
            var r   = el.getBoundingClientRect();
            spot.style.display = 'block';
            spot.style.left   = (r.left - pad) + 'px';
            spot.style.top    = (r.top  - pad) + 'px';
            spot.style.width  = (r.width  + pad * 2) + 'px';
            spot.style.height = (r.height + pad * 2) + 'px';
            el.scrollIntoView({ block: 'nearest', behavior: 'smooth' });

            var cw = 280, ch = 260;
            var cx, cy;
            if (step.pos === 'right' && r.right + cw + 20 < vw) {
                cx = r.right + 14; cy = Math.min(r.top, vh - ch - 20);
            } else if (step.pos === 'left' && r.left - cw - 14 > 0) {
                cx = r.left - cw - 14; cy = Math.min(r.top, vh - ch - 20);
            } else if (step.pos === 'top') {
                cx = Math.max(10, Math.min(r.left + r.width / 2 - cw / 2, vw - cw - 10));
                // prefer above; fall below if not enough room
                cy = r.top - ch - 14;
                if (cy < 10) cy = r.bottom + 14;
            } else {
                cx = Math.max(10, Math.min(r.left + r.width / 2 - cw / 2, vw - cw - 10)); cy = r.bottom + 14;
            }
            card.style.width = cw + 'px';
            card.style.left  = cx + 'px';
            card.style.top   = Math.max(10, Math.min(cy, vh - ch - 10)) + 'px';
        }
    }

    // Show tutorial on first visit, after a short delay to let the page settle
    window.addEventListener('load', function() {
        // Move Help button inside #map so it's anchored to the map top-right corner
        var tutBtn = document.getElementById('tut-btn');
        document.getElementById('map').appendChild(tutBtn);
        tutBtn.style.display = 'block';
        try {
            if (!localStorage.getItem('georef_tutorial_done')) {
                setTimeout(tutStart, 1200);
            }
        } catch(e) {}
    });
    </script>
    @endpush
</x-layouts.georef>
