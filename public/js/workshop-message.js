// Read text in the browser. Normalize a separate search string, never the artwork.
const WorkshopMessage = (() => {
    const digits = s => s.replace(/[٠-٩۰-۹]/g, c => String(c.charCodeAt(0) & 15)).replace(/٫/g, '.');
    const norm = s => digits(s).replace(/[ـً-ٰٟ*]/gu, '').replace(/[إأآٱ]/g, 'ا')
        .replace(/ة/g, 'ه').replace(/\s+/g, ' ').trim().toLowerCase();
    const phone = /(?<!\d)(?:\+?962|00962|0)[\s().-]*7(?:[\s().-]*\d){8}(?!\d)/g;
    const numbered = /^\s*(?:\(?\d{1,3}[.)\-]|[1-9]️⃣)\s*(?!\d)(?=\S)/u;
    const kind = /^(?:(\d+)\s*[x×]?\s*)?(?:ال)?(وشاح امريكي|وشاح|اوشحه|طاقيه|طقيه|طواقي|روب|ارواب)(?=\s|$|[:/،|])/;
    const position = /^(?:من\s+)?(?:ال)?(يمين|يسار|شمال|خلف|جنب|فوق|اعلى|داخل|امام|خارج|مخفي)(?:\s*(?:بالطول|بالعرض|اليسار|اليمين|\(\s*من الداخل\s*\)))?\s*[:：.]/;
    const sides = {يمين:'يمين', شمال:'شمال', يسار:'شمال', خلف:'من الخلف', جنب:'على الجنب',
        فوق:'من الأعلى', اعلى:'من الأعلى', داخل:'من الداخل', مخفي:'من الداخل', امام:'من الأمام', خارج:'من الخارج'};
    const money = /(\d{1,7}(?:[.,]\d{1,2})?)/;
    const amount = text => text.match(money)?.[1].replace(',', '.');
    const colors = /(?:^|[\s/،:])(اسود|ابيض|ذهبي|فضي|بيج|كموني|خمري|عنابي|كحلي|اخضر|احمر|ازرق|وردي|رمادي|بنفسجي|بني)(?=$|[\s/،:])/;
    const color = s => s.replace(/خمر+ي/g, 'خمري').replace(/سيلفر|سلفر|silver/g, 'فضي').match(colors)?.[1];
    const getKind = word => word.includes('امريكي') ? 'american_sash' : /وش/.test(word) ? 'sash' : word.startsWith('ط') ? 'cap' : 'robe';
    const region = /^(?:(?:المحافظه|العنوان|عنوان التوصيل|التوصيل|موقع التسليم)\s*[:：-]?\s*|(?:عمان|اربد|الزرقاء|العقبه|الكرك|المفرق|السلط|جرش|عجلون|الطفيله|معان|مادبا|البلقاء)(?=\s|،|,|$))/;
    const unique = list => [...new Set(list)];
    const warn = (m, s) => m.warnings.push(s);
    function product(kind, quantity = 1) {
        return {kind, quantity, choices:{}, answers:{}, notes:[]};
    }
    function suggestCustomer(member, headerName, single) {
        if (member.customer) return;
        const sash = member.lines.find(line => line.kind === 'sash');
        const sides = ['يمين', 'شمال'].map(side => ({
            side, text: sash?.answers[side]?.split(/[.\n]/)[0].trim()
        })).filter(({text}) => text && !/\d|(?:^|\s)(?:ال)?(?:كليه|جامعه|تخصص|قسم|دفعه|فوج|هندسه|تمريض|علوم|محاسبه|صيدله|طب)(?:\s|$)/.test(norm(text)));
        if (headerName && (single || sides.some(({text}) => norm(text) === norm(headerName)))) {
            member.customer = headerName;
        } else if (sides.length) {
            member.customer = sides[0].text;
            warn(member, 'اسم العميل مقترح من تطريز ال' + sides[0].side + '.');
        }
    }
    function parse(text) {
        const divider = /^[-ـ_—–=•\s]+$/;
        const lines = text.split(/\r?\n|\\(?=\s*(?:\n|$))/u)
            .map(s => s.trim().replace(/^🔸\s*/u, '').replace(/^\*(.*)\*$/u, '$1').trim()
                .replace(/^(\p{Nd}{1,3})\\([.)-])/u, '$1$2').replace(/^(?:\\_)+$/, '_'))
            .filter(Boolean);
        while (lines.length && divider.test(lines.at(-1))) lines.pop();
        const separatedFooter = divider.test(lines.at(-2) || '');
        const blocked = reason => ({members:[], error:reason});
        if (!lines.length) return blocked('الصق رسالة طلب أولاً.');
        if (lines.some(s => /^(?:الطلبات معه|بوليصه|كشف (?:ال)?انتاج|قائمه تطريز|تعديل (?:السعر|الطلب)|الغي |الغاء |اخصم |بدل )/.test(norm(s))
            || (s.split('|').length >= 3 && !kind.test(norm(s).replace(numbered, ''))))) {
            return blocked('تبدو الرسالة كشف تصنيع أو تعديلاً. ألصق تفاصيل الطلب التجاري حتى لا يتكرر الطلب.');
        }
        const groups = [], header = [];
        let section;
        for (const line of lines) {
            if (divider.test(line)) continue;
            const prefix = digits(line).match(numbered);
            if (prefix) {
                // Some lists start with a name and product, then number only students 2 onward.
                if (!section && parseInt(prefix[0].replace('(', ''), 10) === 2 && header.some(row => kind.test(norm(row)))) {
                    groups.push(header.splice(0));
                }
                section = [];
                groups.push(section);
            }
            (section || header).push(line.slice(prefix?.[0].length || 0).trim());
        }
        if (!groups.length) groups.push(header.splice(0));
        if (groups.length > 100) return blocked('قسّم الكشف إلى مجموعات حتى ١٠٠ طلب.');
        const result = {name:'', code:'', address:[], members:[], warnings:[], total:''};
        let previousRobe;
        const shared = [], codes = [];
        const newMember = () => ({customer:'', phones:[], lines:[], warnings:[], agreed:'', deposit:'', deposit_paid:'0'});
        function read(rows, m, index) {
            let item, priorRobe, delivery = false, continuation, lastSide, priceSeen = false;
            const heading = index === -1;
            const last = groups.length > 1 && index === groups.length - 1;
            const addNote = raw => {
                if (item && !item.notes.includes(raw)) item.notes.push(raw);
            };
            function write(side, raw) {
                if (!item) return warn(m, raw);
                if (!raw) { continuation = side; return; }
                if (/^فا+رغ$|^بدون(?: تطريز)?$/.test(norm(raw))) {
                    addNote(side + ' بدون تطريز');
                    return;
                }
                if (side === 'من الخلف' && item.kind === 'sash') {
                    if (item.choices['نوع الوشاح'] === 'عادي') warn(m, 'ورد عادي مع تطريز خلفي، تم اقتراح ملكي.');
                    item.choices['نوع الوشاح'] = 'ملكي';
                }
                if (item.kind === 'cap') {
                    if (item.choices['التطريز'] === 'سادة') warn(m, 'ذُكر تطريز على طاقية سادة. راجع الاختيار.');
                    item.choices['التطريز'] = 'مطرز';
                }
                if (/مثل الصوره|متل الصوره|مع فراش|بدل الصفر|شعار|رسمه/.test(norm(raw))) {
                    addNote(side + ' · ' + raw);
                    warn(m, 'راجع النص والرسم المطلوب · ' + raw);
                    return;
                }
                item.answers[side] = [item.answers[side], raw].filter(Boolean).join('\n');
                lastSide = side;
            }
            for (const [row, raw] of rows.entries()) {
                const s = norm(raw);
                if (!s || /^معلومات الطلب\s*:?$/.test(s)) continue;
                const pos = s.match(position);
                if (pos) {
                    continuation = null;
                    if (!item && ['يمين','يسار','شمال','خلف'].includes(pos[1])) {
                        m.lines.push(item = product('sash'));
                        warn(m, 'وصف الوشاح ناقص، راجع المواصفات.');
                    }
                    const value = raw.slice(raw.search(/[:：.]/) + 1).trim();
                    write(sides[pos[1]], value);
                    if (/الجنب ال(?:يمين|يسار)/.test(s)) addNote(raw);
                    continue;
                }
                const code = s.match(/^(?:كود|رمز)(?:\s+(?:ال)?(?:خصم|مجموعه|دفعه))?\s*[:：#-]?\s*([a-z0-9_\u0621-\u064a-]+)$/i);
                if (code) { codes.push(code[1].toUpperCase()); continue; }
                if (/^(?:اسم (?:العميل|الزبون|الطالب|الخريج|المجموعه)|الاسم|اسم)\s*[:：]/.test(s)) {
                    m.customer = raw.split(/[:：]/).slice(1).join(':').trim();
                    continue;
                }
                const phones = [...digits(raw).matchAll(phone)].map(hit => hit[0].replace(/\D/g, '').replace(/^(?:00)?962/, '0'));
                if (phones.length && !s.startsWith('@')) {
                    const pool = heading || /للمجموعه|المندوب/.test(s) || (last && (delivery || result.total) && !result.members.some(p => p.phones.length))
                        ? shared : m.phones;
                    pool.push(...phones);
                    const extra = digits(raw).replace(phone, '').replace(/(?:رقم|هاتف|الهاتف|للتواصل|تلفون|واتس|موبايل|الرئيسي|البديل|[،:,/+ \-])/g,'');
                    if (extra) warn(m, raw);
                    continue;
                }
                const financial = s.replace(/^\[|\]$/g,'').trim().replace(/(\d)،(?=\d)/g, '$1.');
                if (/^(?:(?:تم دفع |دفع )?(?:ال)?عربون|(?:ال)?مدفوع|دفع |تم دفع|(?:غير|مش) مدفوع)/.test(s)) {
                    const paid = /مدفوع|دفع|واصل|تم استلام/.test(s) && !/غير|مش |لم |ما دفع|ما اندفع|لسه/.test(s);
                    const deposit = amount(s);
                    if (heading || last && (result.total || /للمجموعه/.test(s))) {
                        warn(result, 'عربون للمجموعة، وزّعه على الطلبات مرة واحدة · ' + raw);
                    } else if (deposit && m.deposit && Number(deposit) !== Number(m.deposit)) {
                        warn(m, 'ورد أكثر من مبلغ للعربون، راجع المبلغ المدفوع · ' + raw);
                    } else {
                        m.deposit = deposit ?? m.deposit;
                        m.deposit_paid = paid ? '1' : '0';
                        if (!m.deposit || !/مدفوع|دفع|واصل/.test(s)) warn(m, 'تأكد من مبلغ العربون وحالة الدفع · ' + raw);
                    }
                    continue;
                }
                if (/^(?:ال)?(?:متبقي|باقي|خصم|توصيل\s*[:=]?\s*\d|اجره|مده|هديه)|^(?:يشمل|قبل |نص القيمه)/.test(s)) {
                    warn(m, raw);
                    continue;
                }
                const labelledPrice = /^(?:(?:ال)?(?:سعر|اجمالي|مجموع)(?: (?:الطلب|المجموعه|النهائي|الكلي))?|(?:هيك .* )?حسابك|=)\s*[:=]?\s*\d/.test(financial);
                const currencyPrice = /^\d{1,7}(?:[.,]\d\d?)?\s*(?:د|د\.?ا\.?|دينار|دنانير|jd)$/i.test(financial);
                // A standalone closing decimal is the quote for the entire message.
                // Keep unlabelled robe measurements and multiline embroidery intact.
                const closingPrice = index === groups.length - 1 && row === rows.length - 1
                    && ((/^\d{1,7}[.,]\d{1,2}$/.test(financial) && (!continuation || separatedFooter)
                        && !(item?.kind === 'robe' && /^[12][.,]/.test(financial)))
                        || (separatedFooter && currencyPrice));
                if (labelledPrice || currencyPrice || closingPrice) {
                    if (/\d[.,]\d{3}|\d{8}|(?:عربون|متبقي|مدفوع|توصيل)/.test(financial)) {
                        warn(m, 'راجع المبالغ · ' + raw);
                        continue;
                    }
                    const value = amount(financial);
                    if (heading || (last && (closingPrice || priceSeen || /اجمالي|مجموع|حسابك/.test(s) || result.members.every(p => !p.agreed) && /^\d/.test(s)))) {
                        if (result.total) warn(result, 'راجع مجموع الرسالة · ' + raw);
                        result.total = value;
                    } else if (m.agreed) warn(m, 'ورد سعر آخر · ' + raw);
                    else m.agreed = value;
                    priceSeen = true;
                    continuation = null;
                    continue;
                }
                if (/^[(（].+[)）]$/.test(s) && groups.length > 1 && last && !/مثل|متل|بدون|نفس/.test(s)) {
                    result.name ||= raw.slice(1,-1);
                    continue;
                }
                const start = s.match(kind) || (!item && previousRobe && s === 'نفس السابق' && 'روب'.match(kind));
                if (start) {
                    if (getKind(start[2]) === 'robe') priorRobe = previousRobe;
                    item = product(getKind(start[2]), Number(start[1] || 1));
                    m.lines.push(item);
                    delivery = false;
                    lastSide = continuation = null;
                } else if (region.test(s) || /^(?:جامعه|كليه) /.test(s) && (priceSeen || delivery)) {
                    delivery = true;
                    result.address.push(raw.replace(/^(?:العنوان|عنوان التوصيل|التوصيل)\s*[:：-]?\s*/, ''));
                    continue;
                } else if (delivery) {
                    result.address.push(raw);
                    continue;
                } else if (continuation) {
                    write(continuation, raw);
                    continue;
                } else if (!item) {
                    if (!m.customer && !/^(?:نفس|بدون|شرشوبه|بروش|بكج|متل|مثل|جريده|استلام|طاقيه|كود|التوصيل|@|\d)/.test(s)) m.customer = raw;
                    else warn(m, raw);
                    continue;
                }
                if (!start && /^(?:بدون ط|لا يوجد ط|بدون بروش|بدون بريم|بدون روب)/.test(s)) {
                    addNote(raw);
                    continue;
                }
                if (!start && /^(?:متل|مثل|نفس الخط|مع تطريز|بالعرض|\(|ملاحظ|صوره|صورة)/.test(s)) {
                    addNote(raw);
                    warn(m, 'راجع مرجع التصميم · ' + raw);
                    continue;
                }
                if (!start && /^(?:ال)?كميه\s*[:=]?\s*\d+/.test(s)) {
                    item.quantity = Number(amount(s));
                    continue;
                }
                if (item.kind === 'robe') {
                    if (s.includes('نفس السابق')) {
                        if (priorRobe) {
                            const overrides = {...item.answers};
                            const currentColor = item.color;
                            Object.assign(item, structuredClone(priorRobe), {quantity:item.quantity});
                            Object.assign(item.answers, overrides);
                            if (currentColor) item.color = currentColor;
                        } else warn(m, 'لا يوجد روب سابق في الرسالة. أكمل التفاصيل.');
                    }
                    previousRobe = item;
                    const height = s.match(/(?:ال)?طول(?: الشخص)?\s*[:=]?\s*(\d+(?:[.,]\d+)?)\s*(سم|cm|متر|م|m)?/)
                        || s.match(/(?:^|روب\s+)([12][.,]\d{1,2})\s*(?:متر|م|m)?$/);
                    const weight = s.match(/(?:ال)?وزن\s*[:=]?\s*(\d+(?:[.,]\d+)?)/);
                    if (height) {
                        const h = Number(height[1].replace(',','.'));
                        item.answers['الطول'] = /^(متر|م|m)$/.test(height[2]) || (!height[2] && h >= 1 && h < 3) ? Math.round(h * 100) : h;
                    }
                    if (weight) item.answers['الوزن'] = Number(weight[1].replace(',','.'));
                    if (color(s)) item.color = color(s);
                    if (/جامعه|كليه/.test(s)) {
                        addNote(raw);
                        warn(m, 'تحقق من صنف الروب · ' + raw);
                    }
                    if (start || height || weight || color(s) || s.includes('نفس السابق')) continue;
                }
                if (item.kind === 'sash' || item.kind === 'american_sash') {
                    if (/(?:^|\s|\/)(?:ساده|بدون تطريز)(?:$|\s|\/)/.test(s)) item.plain = true;
                    if (/شراشيب|شرشوب/.test(s)) addNote(raw);
                    const royal = /ملو?كي/.test(s);
                    if (start || royal || /مخمل|قماش|سا?تان|عادي|تطريز|شراشيب|شرشوب|الاطراف|الوسط|زخرف|تشكيل|رفيع/.test(s)) {
                        if (item.kind === 'american_sash') {
                            if (start) item.color = color(s);
                            addNote(raw);
                            warn(m, 'راجع ألوان الوشاح الأمريكي · ' + raw);
                            continue;
                        }
                        if (/مخمل/.test(s)) item.choices['نوع القماش'] = 'مخمل';
                        else if (/سا?تان/.test(s)) item.choices['نوع القماش'] = 'ستان';
                        else if (/قماش/.test(s)) {
                            item.choices['نوع القماش'] = 'عادي';
                            if (!s.includes('عادي')) warn(m, 'تم اقتراح القماش العادي لكلمة «قماش».');
                        }
                        if (royal) item.choices['نوع الوشاح'] = 'ملكي';
                        else if (/وشاح عادي/.test(s)) item.choices['نوع الوشاح'] = 'عادي';
                        const base = color(s.split(/تطريز|شراشيب|شرشوب|اطراف/)[0]);
                        if (base) item.color = base;
                        const thread = color(s.split(/تطريز|الاطراف/)[1] || '');
                        if (thread) item.choices['لون الأطراف والكتابة'] = thread;
                        if (/زخرف|تشكيل|رفيع|مثل الصوره|متل الصوره/.test(s)) addNote(raw);
                        continue;
                    }
                    if (!start && !lastSide && !priceSeen && item.kind === 'sash' && !/^(?:بدون|مع |بروش|جريده|عنوان|كرت|عربون|بكج|مقاس|كود|\d|@)/.test(s)) {
                        write('يمين', raw);
                        warn(m, 'اقتراح لليمين من سطر بلا عنوان · ' + raw);
                        continue;
                    }
                    if (!start && lastSide === 'يمين' && !item.answers['شمال'] && !priceSeen && !/^(?:بدون|مع |بروش|جريده|عنوان|كرت)/.test(s)) {
                        write('شمال', raw);
                        warn(m, 'اقتراح للشمال من سطر بلا عنوان · ' + raw);
                        continue;
                    }
                }
                if (item.kind === 'cap' && (start || /مثلث|مدور|دائر|ساده|مطرز|شرشوب/.test(s))) {
                    if (/مثلث/.test(s)) item.choices['شكل الطاقية'] = 'مثلث';
                    if (/دائر|مدور/.test(s)) item.choices['شكل الطاقية'] = 'مدور';
                    if (/ساده/.test(s)) item.choices['التطريز'] = 'سادة';
                    if (/مطرز/.test(s)) item.choices['التطريز'] = 'مطرز';
                    const thread = color(s.split('شرشوب')[0]);
                    if (thread) addNote('لون تطريز الطاقية · ' + thread);
                    const description = raw.match(/[(（]([^()（）]+)[)）]/u);
                    if (description) addNote(description[1].trim());
                    const tassel = raw.match(/شرشوب[ةه][^/|]*/u);
                    if (tassel) addNote(tassel[0].trim());
                    const at = raw.match(/(?:من\s+)?(الجنب|الخارج|الداخل|فوق|الأعلى|الامام|الأمام)\s*[:：.]\s*(.+)$/u);
                    if (at) write(sides[norm(at[1]).replace(/^ال/,'')] || at[1], at[2]);
                    continue;
                }
                warn(m, raw);
            }
        }
        const common = newMember();
        read(header, common, -1);
        result.name = common.customer;
        result.warnings.push(...common.warnings);
        if (common.lines.length) return blocked('فيه قطع قبل بداية الترقيم. راجع ترقيم أصحاب الطلبات.');
        const groupHeading = header.some(row => /(?:^|\s)(?:ال)?(?:مجموعه|فوج|دفعه)(?:\s|:|$)/.test(norm(row)));
        const headerName = groupHeading ? '' : common.customer;
        groups.forEach((rows, index) => {
            const m = newMember();
            read(rows, m, index);
            // Wait for back embroidery before defaulting, so it never conflicts with an inferred type.
            for (const line of m.lines) {
                if (line.kind === 'sash') line.choices['نوع الوشاح'] ??= 'عادي';
            }
            suggestCustomer(m, headerName, groups.length === 1);
            if (!m.lines.length) warn(m, 'حدّد المنتجات لهذا الطلب.');
            result.members.push(m);
        });
        // Numbering may enumerate extra plain caps for the same graduate.
        const [first, ...extras] = result.members;
        if (extras.length && headerName && first.customer === headerName
            && result.members.every(m => !m.agreed && !m.deposit && m.deposit_paid === '0' && !m.phones.length)
            && extras.every(m => !m.customer && m.lines.length && m.lines.every(line =>
                line.kind === 'cap' && line.choices['التطريز'] === 'سادة' && !Object.keys(line.answers).length))) {
            for (const extra of extras) {
                first.lines.push(...extra.lines);
                first.warnings.push(...extra.warnings);
            }
            first.agreed = result.total;
            result.name = result.total = '';
            result.members = [first];
        }
        if (result.members.some(m => m.lines.length > 100)) return blocked('تجاوز أحد الطلبات حد ١٠٠ سطر منتجات، راجع التقسيم.');
        if (result.members.every(m => !m.lines.length)) return blocked('لم أجد وصفاً واضحاً لمنتج. راجع النص أو استخدم الإدخال اليدوي.');
        if (result.members.length === 1) {
            const m = result.members[0];
            m.customer ||= common.customer;
            m.agreed ||= result.total;
            m.phones.unshift(...shared);
        } else {
            const withPhone = result.members.filter(m => m.phones.length);
            // A single contact block at the top or bottom belongs to the whole list.
            if (withPhone.length === 1 && !shared.length) {
                shared.push(...withPhone[0].phones.splice(0));
            }
        }
        for (const m of result.members) {
            const phones = unique([...m.phones, ...shared]);
            m.phone = phones[0] || '';
            m.second_phone = phones[1] || '';
            if (phones.length > 2) warn(m, 'أرقام إضافية · ' + phones.slice(2).join(' / '));
            if (m.customer.length > 255) { warn(m, 'راجع اسم العميل.'); m.customer = ''; }
        }
        if (unique(codes).length > 1) warn(result, 'ورد أكثر من كود، اختر واحداً · ' + unique(codes).join(' / '));
        else result.code = codes[0] || '';
        return result;
    }

    // Match only active products and options actually offered by this workshop.
    function mapLine(line, catalog, warnings) {
        const candidates = catalog.filter(p => p.kind === line.kind);
        const values = {quantity:line.quantity, options:{}, answers:{}};
        const labels = {robe:'الروب', cap:'الطاقية', sash:'الوشاح', american_sash:'الوشاح الأمريكي'};
        const notes = [...line.notes];
        if (candidates.length !== 1) {
            warnings.push('اختر المنتج يدوياً · ' + labels[line.kind]);
            return values;
        }
        const p = candidates[0];
        values.product_id = p.id;
        if (line.plain) {
            if (Object.keys(line.answers).length) warnings.push('ورد وصف سادة مع كتابة. راجع تخصيص القطعة.');
            else if (p.options.some(o => norm(o.name) === 'التطريز')) line.choices['التطريز'] = 'سادة';
            else values.plain = 1;
        }
        function choice(options, text, label) {
            let matches = options.filter(o => norm(o.name) === norm(text));
            if (!matches.length && label === 'نوع القماش' && text === 'ستان') {
                // The original catalog lists shiny satin as the regular fabric.
                matches = options.filter(o => norm(o.name) === 'ساتان');
                if (!matches.length) matches = options.filter(o => norm(o.name) === 'عادي');
            }
            if (matches.length === 1) return matches[0].id;
            warnings.push('تحقق من ' + label + ' · ' + text);
            return '';
        }
        if (line.color) values.color = choice(p.colors, line.color, 'اللون');
        for (const [label, text] of Object.entries(line.choices)) {
            const field = p.options.find(o => norm(o.name) === norm(label));
            if (field) values.options[field.id] = choice(field.values, text, label);
            else warnings.push(label + ' · ' + text);
        }
        for (const field of p.options) {
            if (values.options[field.id] == null && field.required) {
                values.options[field.id] = '';
                warnings.push('اختر ' + field.name + ' للمنتج ' + p.name);
            }
        }
        for (const [key, text] of Object.entries(line.answers)) {
            const field = p.answers.find(a => norm(a.name) === norm(key) || (['الطول','الوزن'].includes(key) && norm(a.name).startsWith(key)));
            if (field) values.answers[field.id] = text;
            else {
                notes.push(key + ' · ' + text);
                warnings.push('تم حفظ الموضع في ملاحظات التنفيذ · ' + key);
            }
        }
        values.details = notes.join('\n');
        return values;
    }
    return {parse, mapLine, norm};
})();
if (typeof module !== 'undefined') module.exports = WorkshopMessage;
