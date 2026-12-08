export interface RoomType {
    id: number;
    name: string;
    code: string;
}

export interface ReservationData {
    id: number;
    confirmation_number: string;
    guest_name: string;
    status: string;
    check_in_date: string;
    check_out_date: string;
    room_type_id?: number;
}

export interface Cell {
    date: string;
    status: string;
    is_check_in: boolean;
    is_check_out: boolean;
    nights: number;
    reservation: ReservationData | null;
}

export interface ChartRoom {
    id: number;
    number: string;
    floor: string;
    wing: string;
    status: string;
    room_type: RoomType;
    cells: Cell[];
}

export interface UnassignedReservation extends ReservationData {
    nights: number;
    room_type: RoomType;
}

export interface DayAvailability {
    date: string;
    available: number;
    total_rooms: number;
    sold: number;
    blocked: number;
    held: number;
}

export interface MoveQuote {
    room_type_id: number;
    total_minor: number;
    subtotal_minor: number;
    currency: string;
}
