// Course form: regular fee, discount percent and offer fee kept in step (owner 2027-01-01). Only the two fees are sent.
const number = (v) => (String(v).trim() === '' ? null : Number(v));

export function courseFee(regular, fee) {
    return {
        regular,
        fee,
        percent: '',
        init() {
            this.fromFee();
        },
        fromFee() {
            const r = number(this.regular);
            const f = number(this.fee);
            this.percent = r > 0 && f > 0 && r > f ? String(Math.round(((r - f) * 100) / r)) : '';
        },
        fromPercent() {
            const r = number(this.regular);
            const p = number(this.percent);
            if (r > 0 && p !== null && p >= 0 && p < 100) {
                this.fee = String(Math.round((r * (100 - p)) / 100));
            }
        },
        fromRegular() {
            if (number(this.percent) !== null) this.fromPercent();
            else this.fromFee();
        },
    };
}
