/** Координаты */
export interface LocationDTO {
    latitude: number,
    longitude: number,
}

/** Источник найденных локаций */
export type LocationProvider = 'bitrix' | 'dadata'

/** Тип локации */
export type LocationType = 'country' | 'region' | 'subregion' | 'city' | 'village'

/** Уровень адреса: регион, район, город, населённый пункт */
export interface LocationAreaDTO {
    name: string,
    type: string | null,       // Краткий тип: «г», «обл», «д»
    typeFull: string | null,   // Полный тип: «город», «область»
    fiasId: string | null,
    kladrId: string | null,
    isoCode: string | null     // Только у региона (RU-MOS)
}

/**
 * Найденная локация.
 * Стандартные локации Bitrix заполняют id, code, name, type и path.
 * DaData добавляет guid, координаты, индекс, часовой пояс и разбор адреса по уровням.
 */
export interface LocationItemDTO {
    provider: LocationProvider,
    id: string | null,                 // ID локации Bitrix (у DaData null)
    code: string | null,               // Код локации Bitrix (только у провайдера bitrix)
    name: string,
    fullName: string,
    unrestrictedValue: string | null,  // Полный адрес одной строкой (DaData)
    type: LocationType | null,
    path: string[],                    // Вышестоящие уровни от крупного к мелкому, без самой локации
    guid: string | null,               // ФИАС-идентификатор населённого пункта (для ApiShip — cityGuid)
    fiasId: string | null,
    kladrId: string | null,
    fiasLevel: number | null,
    postalCode: string | null,
    countryIso: string | null,
    federalDistrict: string | null,
    region: LocationAreaDTO | null,
    area: LocationAreaDTO | null,
    city: LocationAreaDTO | null,
    settlement: LocationAreaDTO | null,
    location: LocationDTO | null,      // Координаты
    timezone: string | null,
    okato: string | null,
    oktmo: string | null,
    geonameId: string | null,
    population: number | null,
    capitalMarker: number | null       // 0 — не центр, 1 — центр района, 2 — центр региона, 3 — центр района региона
}

/** Ответ GET /bitrix/api/v1/location/search?query=... */
export interface LocationSearchDTO {
    provider: LocationProvider,
    items: LocationItemDTO[]
}
