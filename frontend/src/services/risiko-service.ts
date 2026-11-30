import { identifikasiRisikoService } from './risiko/identifikasi-risiko-service'
import { konteksOperasionalService } from './risiko/konteks-operasional-service'
import { konteksStrategisService } from './risiko/konteks-strategis-service'

export {
  identifikasiRisikoService,
  konteksOperasionalService,
  konteksStrategisService,
}

export const risikoService = {
  ...konteksStrategisService,
  ...konteksOperasionalService,
  ...identifikasiRisikoService,
}
